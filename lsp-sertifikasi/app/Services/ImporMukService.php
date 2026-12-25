<?php

namespace App\Services;

use App\Models\DokumenManajerMutu;
use App\Models\MukFolder;
use App\Models\MukSkema;
use App\Models\MukTahun;
use Illuminate\Http\File;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/**
 * Impor banyak file MUK sekaligus dari ZIP atau folder, mengikuti susunan foldernya:
 *
 *   Nama Skema/Nama Folder/file.docx   → skema "Nama Skema", folder "Nama Folder"
 *   Nama Skema/file.docx               → skema "Nama Skema", folder "Umum"
 *   Kelompok/Nama Skema/file.docx      → skema "Nama Skema", folder "Kelompok"
 *        (Kelompok = folder teratas yang semua subfoldernya bernama sama dengan folder skema,
 *         contoh: "Contoh Output TPD/Staf Administrasi/...")
 *
 * Satu folder pembungkus di paling atas (mis. "MUK Skema 2026/") dilewati otomatis.
 * Nomor di depan nama file ("02 FR.APL 01 …") menjadi urutan dan dibuang dari nama dokumen.
 * Aman diulang: file dengan nama yang sama di folder yang sama dilewati.
 */
class ImporMukService
{
    public const FOLDER_UMUM = 'Umum';

    private const DISK = 'private';

    /** File sampah sistem operasi / Office yang selalu dilewati diam-diam. */
    private const SAMPAH = ['.ds_store', 'thumbs.db', 'desktop.ini'];

    /**
     * Daftar berkas dari folder di disk.
     *
     * @return list<array{rel: string, ukuran: int, waktu: int, sementara: bool, ambil: \Closure(): string}>
     */
    public function dariFolder(string $folder): array
    {
        $folder = rtrim(str_replace('\\', '/', realpath($folder) ?: $folder), '/');
        $hasil  = [];
        $iter   = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($folder, \FilesystemIterator::SKIP_DOTS));
        foreach ($iter as $f) {
            if (! $f->isFile()) {
                continue;
            }
            $abs     = str_replace('\\', '/', $f->getPathname());
            $hasil[] = [
                'rel'    => ltrim(substr($abs, strlen($folder)), '/'),
                'ukuran' => (int) $f->getSize(),
                'waktu'     => (int) $f->getMTime(),
                'sementara' => false,
                'ambil'     => fn () => $abs,
            ];
        }
        return $hasil;
    }

    /**
     * Daftar berkas dari ZIP. File baru diekstrak satu per satu ke file sementara saat diimpor,
     * dan path di dalam ZIP tidak pernah dipakai sebagai path tujuan (aman dari zip-slip).
     *
     * @return list<array{rel: string, ukuran: int, waktu: int, sementara: bool, ambil: \Closure(): string}>
     */
    public function dariZip(ZipArchive $zip): array
    {
        $hasil = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            if (! $stat || str_ends_with($stat['name'], '/')) {
                continue;
            }
            $hasil[] = [
                'rel'    => $stat['name'],
                'ukuran' => (int) $stat['size'],
                'waktu'     => (int) $stat['mtime'],
                'sementara' => true,
                'ambil'     => function () use ($zip, $i) {
                    $tmp = tempnam(sys_get_temp_dir(), 'muk');
                    $in  = $zip->getStream($zip->getNameIndex($i));
                    if ($in === false) {
                        throw new RuntimeException('Gagal membaca file dari ZIP.');
                    }
                    $out = fopen($tmp, 'wb');
                    stream_copy_to_stream($in, $out);
                    fclose($in);
                    fclose($out);
                    return $tmp;
                },
            ];
        }
        return $hasil;
    }

    /**
     * @param list<array{rel: string, ukuran: int, waktu: int, sementara: bool, ambil: \Closure(): string}> $berkas
     * @return array{baru: int, ada: int, lewat: int, skema: int, folder: int, baris: list<array{status: string, skema: ?string, folder: ?string, nama: string, ket: ?string}>}
     */
    public function impor(MukTahun $tahun, array $berkas, bool $coba, ?int $userId = null): array
    {
        $hasil = ['baru' => 0, 'ada' => 0, 'lewat' => 0, 'skema' => 0, 'folder' => 0, 'baris' => []];

        $berkas = array_values(array_filter(array_map(fn ($b) => ['rel' => $this->rapikanPath($b['rel'])] + $b, $berkas), fn ($b) => $b['rel'] !== null));
        $skemaAda = $tahun->exists ? $tahun->skemas()->pluck('nama')->map(fn ($n) => mb_strtolower($n))->all() : [];
        $berkas = $this->bukaPembungkus($berkas, $skemaAda);
        $kelompok = $this->folderKelompok($berkas);

        $skemaBaru = [];
        $folderBaru = [];

        foreach ($berkas as $b) {
            $bagian = explode('/', $b['rel']);
            $file   = array_pop($bagian);
            $nama   = $this->namaDokumen($file);

            if ($bagian === []) {
                $hasil['lewat']++;
                $hasil['baris'][] = ['status' => 'lewat', 'skema' => null, 'folder' => null, 'nama' => $file, 'ket' => 'Tidak berada di dalam folder skema'];
                continue;
            }

            [$namaSkema, $namaFolder] = $this->skemaDanFolder($bagian, $kelompok);
            $baris = ['skema' => $namaSkema, 'folder' => $namaFolder, 'nama' => $file];

            if ($alasan = $this->alasanTolak($file, $b['ukuran'])) {
                $hasil['lewat']++;
                $hasil['baris'][] = ['status' => 'lewat', 'ket' => $alasan] + $baris;
                continue;
            }

            $skema  = $this->cariSkema($tahun, $namaSkema);
            $folder = $skema ? $this->cariFolder($skema, $namaFolder) : null;

            if ($folder && $folder->dokumens()->where('file_name', $file)->exists()) {
                $hasil['ada']++;
                $hasil['baris'][] = ['status' => 'ada', 'ket' => 'Sudah ada, dilewati'] + $baris;
                continue;
            }

            $path = null;
            $tmp  = null;
            try {
                // Isi file diperiksa juga saat cek, supaya daftar "akan diimpor" sama dengan hasil sebenarnya.
                $tmp = ($b['ambil'])();
                if ($alasan = $this->alasanTolakIsi($file, $tmp)) {
                    $hasil['lewat']++;
                    $hasil['baris'][] = ['status' => 'lewat', 'ket' => $alasan] + $baris;
                    continue;
                }

                if ($coba) {
                    $skemaBaru[mb_strtolower($namaSkema)] = $skema === null;
                    $folderBaru[mb_strtolower($namaSkema . '/' . $namaFolder)] = $folder === null;
                    $hasil['baru']++;
                    $hasil['baris'][] = ['status' => 'baru', 'ket' => null] + $baris;
                    continue;
                }

                DB::transaction(function () use (&$skema, &$folder, &$path, &$hasil, $tahun, $namaSkema, $namaFolder, $tmp, $file, $nama, $b, $userId) {
                    if (! $skema) {
                        $skema = MukSkema::create(['muk_tahun_id' => $tahun->id, 'nama' => $namaSkema]);
                        $hasil['skema']++;
                    }
                    if (! $folder) {
                        $folder = MukFolder::create(['muk_skema_id' => $skema->id, 'nama' => $namaFolder]);
                        $hasil['folder']++;
                    }

                    $ext  = strtolower(pathinfo($file, PATHINFO_EXTENSION));
                    $path = Storage::disk(self::DISK)->putFileAs('manajer-mutu/muk', new File($tmp), Str::random(40) . '.' . $ext);
                    if (! $path) {
                        throw new RuntimeException('Gagal menyimpan file.');
                    }

                    DokumenManajerMutu::create([
                        'jenis'           => 'muk',
                        'nama_dokumen'    => $nama['nama'],
                        'urutan'          => $nama['urutan'],
                        'muk_folder_id'   => $folder->id,
                        'tanggal_dokumen' => $b['waktu'] > 0 ? date('Y-m-d', $b['waktu']) : now()->toDateString(),
                        'file_path'       => $path,
                        'file_name'       => $file,
                        'file_mime'       => (string) (mime_content_type($tmp) ?: 'application/octet-stream'),
                        'file_size'       => (int) filesize($tmp),
                        'uploaded_by'     => $userId,
                    ]);
                });

                $hasil['baru']++;
                $hasil['baris'][] = ['status' => 'baru', 'ket' => null] + $baris;
            } catch (\Throwable $e) {
                if ($path) {
                    Storage::disk(self::DISK)->delete($path);
                }
                report($e);
                $hasil['lewat']++;
                $hasil['baris'][] = ['status' => 'lewat', 'ket' => 'Gagal disimpan, coba lagi'] + $baris;
            } finally {
                if ($tmp && $b['sementara']) {
                    @unlink($tmp);
                }
            }
        }

        if ($coba) {
            $hasil['skema']  = count(array_filter($skemaBaru));
            $hasil['folder'] = count(array_filter($folderBaru));
        }

        return $hasil;
    }

    /** Nama dokumen dari nama file: tanpa ekstensi, nomor di depan jadi urutan. */
    public function namaDokumen(string $file): array
    {
        $nama   = trim(preg_replace('/\s+/u', ' ', pathinfo($file, PATHINFO_FILENAME)));
        $urutan = null;
        if (preg_match('/^(\d{1,4})[\s._\-)]+(.+)$/u', $nama, $m)) {
            $urutan = (int) $m[1];
            $nama   = trim($m[2]);
        }
        return ['nama' => mb_substr($nama !== '' ? $nama : $file, 0, 255), 'urutan' => $urutan];
    }

    // ── Bantuan ────────────────────────────────────────────────────────

    /** Path relatif bersih memakai '/', atau null bila sampah / tidak aman. */
    private function rapikanPath(string $rel): ?string
    {
        $bagian = array_values(array_filter(explode('/', str_replace('\\', '/', $rel)), fn ($p) => $p !== '' && $p !== '.'));
        if ($bagian === [] || in_array('..', $bagian, true) || in_array('__MACOSX', $bagian, true)) {
            return null;
        }
        $file = end($bagian);
        if (str_starts_with($file, '.') || str_starts_with($file, '~$') || in_array(mb_strtolower($file), self::SAMPAH, true)) {
            return null;
        }
        return implode('/', array_map(fn ($p) => trim(preg_replace('/\s+/u', ' ', $p)), $bagian));
    }

    /**
     * Lewati folder pembungkus (mis. "MUK Skema 2026/") selama semua berkas ada di dalam satu folder yang sama.
     * Satu folder teratas TIDAK dibuka (dianggap folder skema) bila:
     *  - namanya sudah jadi skema di tahun ini, atau
     *  - isinya cuma sedalam folder/file (berarti itu skema/folder/file, ZIP satu skema).
     *
     * @param  string[]  $skemaAda nama skema (huruf kecil) yang sudah ada di tahun ini
     */
    private function bukaPembungkus(array $berkas, array $skemaAda = []): array
    {
        while ($berkas !== []) {
            $akar = array_unique(array_map(fn ($b) => str_contains($b['rel'], '/') ? strtok($b['rel'], '/') : null, $berkas));
            if (count($akar) !== 1 || reset($akar) === null || in_array(mb_strtolower(reset($akar)), $skemaAda, true)) {
                break;
            }
            $sisa = array_map(fn ($b) => substr($b['rel'], strpos($b['rel'], '/') + 1), $berkas);
            if (! array_filter($sisa, fn ($r) => substr_count($r, '/') >= 2)) {
                break;
            }
            foreach ($berkas as $i => $b) {
                $berkas[$i]['rel'] = $sisa[$i];
            }
        }
        return $berkas;
    }

    /** @return array<string, true> nama (huruf kecil) folder teratas yang berisi folder-folder skema */
    private function folderKelompok(array $berkas): array
    {
        $atas = [];
        $sub  = [];
        foreach ($berkas as $b) {
            $bagian = explode('/', $b['rel']);
            if (count($bagian) < 2) {
                continue;
            }
            $a = mb_strtolower($bagian[0]);
            $atas[$a] = true;
            if (count($bagian) >= 3) {
                $sub[$a][mb_strtolower($bagian[1])] = true;
            }
        }

        $kelompok = [];
        foreach ($sub as $a => $daftar) {
            $semuaSkema = ! array_diff_key($daftar, $atas) && ! isset($daftar[$a]);
            if ($semuaSkema) {
                $kelompok[$a] = true;
            }
        }
        return $kelompok;
    }

    /** @return array{0: string, 1: string} [nama skema, nama folder] */
    private function skemaDanFolder(array $folderPath, array $kelompok): array
    {
        $atas = $folderPath[0];
        if (isset($kelompok[mb_strtolower($atas)]) && isset($folderPath[1])) {
            $skema  = $folderPath[1];
            $folder = $atas;
            $sisa   = array_slice($folderPath, 2);
        } else {
            $skema  = $atas;
            $folder = $folderPath[1] ?? self::FOLDER_UMUM;
            $sisa   = array_slice($folderPath, 2);
        }
        // Folder lebih dalam dari satu tingkat digabung ke nama folder: "Metode Portofolio - Bukti".
        if ($sisa) {
            $folder .= ' - ' . implode(' - ', $sisa);
        }
        return [mb_substr($skema, 0, 255), mb_substr($folder, 0, 255)];
    }

    private function alasanTolak(string $file, int $ukuran): ?string
    {
        $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        if (! in_array($ext, DokumenManajerMutu::EKSTENSI, true)) {
            return 'Format .' . ($ext ?: '?') . ' tidak didukung';
        }
        if ($ukuran > DokumenManajerMutu::MAKS_KB * 1024) {
            return 'Lebih dari 20 MB';
        }
        if ($ukuran === 0) {
            return 'File kosong';
        }
        return null;
    }

    /** Isi file (dibaca server) harus cocok dengan ekstensinya, sama seperti upload biasa. */
    private function alasanTolakIsi(string $file, string $tmp): ?string
    {
        $ext  = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        $mime = strtolower((string) mime_content_type($tmp));
        return in_array($mime, DokumenManajerMutu::MIME_PER_EKSTENSI[$ext] ?? [], true)
            ? null
            : 'Isi file tidak sesuai formatnya';
    }

    private function cariSkema(MukTahun $tahun, string $nama): ?MukSkema
    {
        return MukSkema::where('muk_tahun_id', $tahun->id)->whereRaw('LOWER(nama) = ?', [mb_strtolower($nama)])->first();
    }

    private function cariFolder(MukSkema $skema, string $nama): ?MukFolder
    {
        return MukFolder::where('muk_skema_id', $skema->id)->whereRaw('LOWER(nama) = ?', [mb_strtolower($nama)])->first();
    }
}

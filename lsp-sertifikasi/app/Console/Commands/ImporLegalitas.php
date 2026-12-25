<?php

namespace App\Console\Commands;

use App\Models\DokumenManajerMutu;
use App\Models\KategoriDokumenMutu;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Impor PDF legalitas LSP KAP ke Sistem Manajemen Mutu sesuai daftar di
 * database/data/legalitas-lsp-kap.php.
 *
 *   php artisan smm:impor-legalitas "storage/app/impor/Legalitas LSP KAP - Impor" --coba   → hanya cek, tidak menyimpan
 *   php artisan smm:impor-legalitas "storage/app/impor/Legalitas LSP KAP - Impor"          → impor
 *   ... --jenis=dokumen   → hanya jenis tertentu (bisa dipisah koma: dokumen,tuk)
 *
 * Entri MUK di daftar dilewati: MUK sekarang disusun per tahun/skema/folder dan diunggah lewat menu MUK.
 *
 * Aman dijalankan ulang: dokumen dengan jenis + nama yang sama dilewati. Tidak ada migrasi,
 * tidak ada data yang dihapus atau diubah.
 */
class ImporLegalitas extends Command
{
    protected $signature = 'smm:impor-legalitas
                            {folder : Folder berisi PDF hasil rename (relatif ke folder aplikasi atau path lengkap)}
                            {--jenis= : Hanya jenis ini, pisahkan dengan koma (mis. dokumen)}
                            {--coba : Hanya menampilkan apa yang akan diimpor}';

    protected $description = 'Impor PDF legalitas LSP KAP ke direktori Manajer Mutu';

    private const DISK = 'private';

    public function handle(): int
    {
        $folder = $this->folder((string) $this->argument('folder'));
        if ($folder === null) {
            $this->error('Folder tidak ditemukan: ' . $this->argument('folder'));
            return self::FAILURE;
        }

        $daftar = array_values(array_filter(
            require database_path('data/legalitas-lsp-kap.php'),
            fn ($d) => $d['jenis'] !== 'muk',
        ));
        if ($jenis = $this->option('jenis')) {
            $pilih = array_map('trim', explode(',', (string) $jenis));
            if ($salah = array_diff($pilih, DokumenManajerMutu::jenisUmum())) {
                $this->error('Jenis tidak dikenal: ' . implode(', ', $salah) . '. Pilihan: ' . implode(', ', DokumenManajerMutu::jenisUmum()));
                return self::FAILURE;
            }
            $daftar = array_values(array_filter($daftar, fn ($d) => in_array($d['jenis'], $pilih, true)));
        }
        $coba   = (bool) $this->option('coba');

        $hitung = ['baru' => 0, 'ada' => 0, 'gagal' => 0];
        $baris  = [];

        foreach ($daftar as $d) {
            // Folder hasil rename (nama baru) atau folder asli yang masih bernomor.
            $path = $folder . DIRECTORY_SEPARATOR . $d['file'];
            if (! is_file($path) && is_file($asli = $folder . DIRECTORY_SEPARATOR . $d['asli'])) {
                $path = $asli;
            }
            $status = $this->impor($d, $path, $coba);
            $hitung[$status[0]]++;
            $baris[] = [$status[1], DokumenManajerMutu::JENIS[$d['jenis']]['label'] ?? $d['jenis'], $d['kategori'] ?? '-', $d['tanggal'], Str::limit($d['nama'], 70)];
        }

        $this->table(['Status', 'Jenis', 'Kategori', 'Tanggal', 'Nama dokumen'], $baris);
        $this->info(sprintf(
            '%s%d dokumen baru, %d sudah ada (dilewati), %d gagal.',
            $coba ? '[COBA, tidak ada yang disimpan] ' : '',
            $hitung['baru'], $hitung['ada'], $hitung['gagal'],
        ));

        return $hitung['gagal'] > 0 ? self::FAILURE : self::SUCCESS;
    }

    /** @return array{0: string, 1: string} [kunci hitungan, label status] */
    private function impor(array $d, string $path, bool $coba): array
    {
        if (! isset(DokumenManajerMutu::JENIS[$d['jenis']])) {
            return ['gagal', 'jenis tidak dikenal'];
        }
        $info = DokumenManajerMutu::JENIS[$d['jenis']];

        if (DokumenManajerMutu::where('jenis', $d['jenis'])->where('nama_dokumen', $d['nama'])->exists()) {
            return ['ada', 'sudah ada'];
        }
        if (! is_file($path)) {
            return ['gagal', 'file tidak ada'];
        }
        if (filesize($path) > DokumenManajerMutu::MAKS_KB * 1024) {
            return ['gagal', 'lebih dari 20 MB'];
        }
        if (file_get_contents($path, false, null, 0, 5) !== '%PDF-') {
            return ['gagal', 'bukan PDF'];
        }
        if ($info['punya_kategori'] && empty($d['kategori'])) {
            return ['gagal', 'kategori kosong'];
        }

        if ($coba) {
            return ['baru', 'akan diimpor'];
        }

        $kategoriId = $info['punya_kategori'] ? $this->kategori($d['kategori'])->id : null;

        $disimpan = Storage::disk(self::DISK)->putFileAs(
            "manajer-mutu/{$d['jenis']}",
            new \Illuminate\Http\File($path),
            Str::random(40) . '.pdf',
        );
        if (! $disimpan) {
            return ['gagal', 'gagal menyimpan file'];
        }

        try {
            DokumenManajerMutu::create([
                'jenis'           => $d['jenis'],
                'status'          => $info['punya_status'] ? DokumenManajerMutu::STATUS_BERLAKU : null,
                'nama_dokumen'    => $d['nama'],
                'kategori_id'     => $kategoriId,
                'tanggal_dokumen' => $d['tanggal'],
                'file_path'       => $disimpan,
                'file_name'       => $d['file'],
                'file_mime'       => 'application/pdf',
                'file_size'       => filesize($path),
                'uploaded_by'     => null,
            ]);
        } catch (\Throwable $e) {
            Storage::disk(self::DISK)->delete($disimpan);
            throw $e;
        }

        return ['baru', 'diimpor'];
    }

    /** Kategori dari master; nama dicocokkan tanpa beda huruf besar/kecil, dibuat kalau belum ada. */
    private function kategori(string $nama): KategoriDokumenMutu
    {
        return KategoriDokumenMutu::whereRaw('LOWER(nama) = ?', [mb_strtolower($nama)])->first()
            ?? KategoriDokumenMutu::create(['nama' => $nama]);
    }

    private function folder(string $folder): ?string
    {
        foreach ([$folder, base_path($folder)] as $coba) {
            if (is_dir($coba)) {
                return rtrim(realpath($coba), DIRECTORY_SEPARATOR);
            }
        }
        return null;
    }
}

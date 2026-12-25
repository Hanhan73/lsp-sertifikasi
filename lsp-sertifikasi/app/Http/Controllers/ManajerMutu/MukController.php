<?php

namespace App\Http\Controllers\ManajerMutu;

use App\Http\Controllers\Controller;
use App\Models\DokumenManajerMutu;
use App\Models\MukFolder;
use App\Models\MukSkema;
use App\Models\MukTahun;
use App\Services\ImporMukService;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Throwable;
use ZipArchive;

/**
 * Direktori MUK: Tahun → Skema → Folder → File. Skema & folder diketik sendiri oleh manajer mutu.
 * Preview & download file tetap lewat DokumenController (jenis 'muk').
 */
class MukController extends Controller
{
    private const DISK = 'private';

    /** Maksimal file sekali upload manual (lebih dari ini pakai Impor ZIP). */
    private const MAKS_UPLOAD = 30;

    /** Batas ZIP yang diterima aplikasi (KB). Server bisa punya batas lebih kecil. */
    private const MAKS_ZIP_KB = 512000;

    public function index(Request $request)
    {
        $tahuns = MukTahun::withCount('skemas')->orderByDesc('tahun')->get();
        $jumlahFile = DokumenManajerMutu::query()
            ->join('muk_folder as f', 'f.id', '=', 'dokumen_manajer_mutu.muk_folder_id')
            ->join('muk_skema as s', 's.id', '=', 'f.muk_skema_id')
            ->selectRaw('s.muk_tahun_id, COUNT(*) AS n')->groupBy('s.muk_tahun_id')->pluck('n', 'muk_tahun_id');

        $tahun = $tahuns->firstWhere('id', (int) $request->query('tahun'))
            ?? $tahuns->first(fn ($t) => $t->isBerlaku())
            ?? $tahuns->first();

        $skemas = collect();
        $skema = $folder = null;
        $folders = collect();
        $dokumens = collect();
        $q = trim((string) $request->query('q', ''));
        $hasilCari = null;

        if ($tahun) {
            $skemas = $tahun->skemas()->withCount('dokumens')->get();
            $skema  = $skemas->firstWhere('id', (int) $request->query('skema')) ?? $skemas->first();

            if ($q !== '') {
                $hasilCari = DokumenManajerMutu::with('mukFolder.skema')
                    ->whereHas('mukFolder.skema', fn ($s) => $s->where('muk_tahun_id', $tahun->id))
                    ->where(fn ($w) => $w->where('nama_dokumen', 'like', "%{$q}%")->orWhere('file_name', 'like', "%{$q}%"))
                    ->orderBy('nama_dokumen')->limit(300)->get();
            } elseif ($skema) {
                $folders = $skema->folders()->withCount('dokumens')->get();
                $folder  = $folders->firstWhere('id', (int) $request->query('folder')) ?? $folders->first();
                $dokumens = $folder ? $folder->dokumensUrut()->get() : collect();
            }
        }

        return view('manajer-mutu.muk.index', [
            'tahuns'     => $tahuns,
            'jumlahFile' => $jumlahFile,
            'tahun'      => $tahun,
            'skemas'     => $skemas,
            'skema'      => $skema,
            'folders'    => $folders,
            'folder'     => $folder,
            'dokumens'   => $dokumens,
            'q'          => $q,
            'hasilCari'  => $hasilCari,
            'semuaFolder' => $tahun
                ? MukFolder::with('skema')->whereHas('skema', fn ($s) => $s->where('muk_tahun_id', $tahun->id))->get()
                    ->sortBy(fn ($f) => mb_strtolower($f->skema->nama . ' / ' . $f->nama))->values()
                : collect(),
            'batasServer' => $this->batasUploadServer(),
            'maksUpload'  => self::MAKS_UPLOAD,
        ]);
    }

    // ── Tahun ───────────────────────────────────────────────────────────

    public function tahunStore(Request $request)
    {
        $data = $request->validate($this->aturanTahun(), $this->pesanTahun());
        $tahun = MukTahun::create($data);
        return $this->ke($tahun)->with('success', "Tahun {$tahun->tahun} ditambahkan.");
    }

    public function tahunUpdate(Request $request, MukTahun $tahun)
    {
        $data = $request->validate($this->aturanTahun($tahun->id), $this->pesanTahun());
        $tahun->update($data);
        return $this->ke($tahun)->with('success', "Tahun {$tahun->tahun} diperbarui ({$tahun->status_label}).");
    }

    public function tahunDestroy(MukTahun $tahun)
    {
        if ($tahun->skemas()->exists()) {
            return $this->ke($tahun)->with('error', "Tahun {$tahun->tahun} masih berisi skema. Hapus skemanya dulu.");
        }
        $tahun->delete();
        return redirect()->route('manajer-mutu.muk.index')->with('success', "Tahun {$tahun->tahun} dihapus.");
    }

    // ── Skema ───────────────────────────────────────────────────────────

    public function skemaStore(Request $request, MukTahun $tahun)
    {
        $nama  = $this->validasiNama($request, 'muk_skema', 'muk_tahun_id', $tahun->id, 'Skema');
        $skema = MukSkema::create(['muk_tahun_id' => $tahun->id, 'nama' => $nama]);
        return $this->ke($tahun, $skema)->with('success', "Skema \"{$nama}\" ditambahkan.");
    }

    public function skemaUpdate(Request $request, MukSkema $skema)
    {
        $nama = $this->validasiNama($request, 'muk_skema', 'muk_tahun_id', $skema->muk_tahun_id, 'Skema', $skema->id);
        $skema->update(['nama' => $nama]);
        return $this->ke($skema->tahun, $skema)->with('success', "Nama skema diubah menjadi \"{$nama}\".");
    }

    public function skemaDestroy(MukSkema $skema)
    {
        if ($skema->dokumens()->exists()) {
            return $this->ke($skema->tahun, $skema)->with('error', "Skema \"{$skema->nama}\" masih berisi file. Hapus filenya dulu.");
        }
        DB::transaction(function () use ($skema) {
            $skema->folders()->delete();
            $skema->delete();
        });
        return $this->ke($skema->tahun)->with('success', "Skema \"{$skema->nama}\" dihapus.");
    }

    // ── Folder ──────────────────────────────────────────────────────────

    public function folderStore(Request $request, MukSkema $skema)
    {
        $nama   = $this->validasiNama($request, 'muk_folder', 'muk_skema_id', $skema->id, 'Folder');
        $folder = MukFolder::create(['muk_skema_id' => $skema->id, 'nama' => $nama]);
        return $this->ke($skema->tahun, $skema, $folder)->with('success', "Folder \"{$nama}\" ditambahkan.");
    }

    public function folderUpdate(Request $request, MukFolder $folder)
    {
        $nama = $this->validasiNama($request, 'muk_folder', 'muk_skema_id', $folder->muk_skema_id, 'Folder', $folder->id);
        $folder->update(['nama' => $nama]);
        return $this->ke($folder->skema->tahun, $folder->skema, $folder)->with('success', "Nama folder diubah menjadi \"{$nama}\".");
    }

    public function folderDestroy(MukFolder $folder)
    {
        $skema = $folder->skema;
        if ($folder->dokumens()->exists()) {
            return $this->ke($skema->tahun, $skema, $folder)->with('error', "Folder \"{$folder->nama}\" masih berisi file. Hapus atau pindahkan filenya dulu.");
        }
        $folder->delete();
        return $this->ke($skema->tahun, $skema)->with('success', "Folder \"{$folder->nama}\" dihapus.");
    }

    // ── File ────────────────────────────────────────────────────────────

    /** Upload satu atau beberapa file sekaligus ke satu folder. Nama dokumen diambil dari nama file. */
    public function fileStore(Request $request, MukFolder $folder, ImporMukService $service)
    {
        $ekstensi = implode(',', DokumenManajerMutu::EKSTENSI);
        $request->validate([
            'files'   => ['required', 'array', 'max:' . self::MAKS_UPLOAD],
            'files.*' => ['bail', 'file', "extensions:{$ekstensi}", 'max:' . DokumenManajerMutu::MAKS_KB,
                function (string $attribute, mixed $file, \Closure $fail) {
                    if (! $file instanceof UploadedFile || ! $file->isValid()) {
                        return;
                    }
                    $ext = strtolower($file->getClientOriginalExtension());
                    if (! in_array(strtolower((string) $file->getMimeType()), DokumenManajerMutu::MIME_PER_EKSTENSI[$ext] ?? [], true)) {
                        $fail("Isi file {$file->getClientOriginalName()} tidak sesuai formatnya.");
                    }
                }],
        ], [
            'files.required'    => 'Pilih minimal satu file.',
            'files.max'         => 'Maksimal ' . self::MAKS_UPLOAD . ' file sekali upload. Untuk lebih banyak, pakai Impor ZIP.',
            'files.*.file'      => 'Ada file yang gagal diunggah. Silakan coba lagi.',
            'files.*.uploaded'  => 'Ada file yang gagal diunggah. Pastikan ukurannya tidak lebih dari 20 MB.',
            'files.*.extensions' => 'Format file tidak didukung. Gunakan PDF, Word, Excel, PowerPoint, JPG, atau PNG.',
            'files.*.max'       => 'Ukuran tiap file maksimal 20 MB.',
        ]);

        $baru = 0;
        $ada  = [];
        foreach ($request->file('files') as $file) {
            $namaFile = $this->namaAsli($file);
            if ($folder->dokumens()->where('file_name', $namaFile)->exists()) {
                $ada[] = $namaFile;
                continue;
            }
            $path = $file->storeAs('manajer-mutu/muk', Str::random(40) . '.' . strtolower($file->getClientOriginalExtension()), self::DISK);
            if (! $path) {
                return $this->ke($folder->skema->tahun, $folder->skema, $folder)->with('error', 'File gagal disimpan. Silakan coba lagi.');
            }
            $nama = $service->namaDokumen($namaFile);
            try {
                DokumenManajerMutu::create([
                    'jenis'           => 'muk',
                    'nama_dokumen'    => $nama['nama'],
                    'urutan'          => $nama['urutan'],
                    'muk_folder_id'   => $folder->id,
                    'tanggal_dokumen' => now()->toDateString(),
                    'file_path'       => $path,
                    'file_name'       => $namaFile,
                    'file_mime'       => (string) ($file->getMimeType() ?: 'application/octet-stream'),
                    'file_size'       => (int) $file->getSize(),
                    'uploaded_by'     => $request->user()->id,
                ]);
                $baru++;
            } catch (Throwable $e) {
                Storage::disk(self::DISK)->delete($path);
                Log::error('Gagal menyimpan file MUK', ['error' => $e->getMessage()]);
                return $this->ke($folder->skema->tahun, $folder->skema, $folder)->with('error', 'File gagal disimpan. Silakan coba lagi.');
            }
        }

        $pesan = "{$baru} file diunggah ke folder \"{$folder->nama}\".";
        if ($ada) {
            $pesan .= ' ' . count($ada) . ' file dilewati karena namanya sudah ada di folder ini.';
        }
        return $this->ke($folder->skema->tahun, $folder->skema, $folder)->with($baru ? 'success' : 'error', $pesan);
    }

    /** Ubah nama/urutan, atau pindahkan file ke folder lain di tahun yang sama. */
    public function fileUpdate(Request $request, DokumenManajerMutu $dokumen)
    {
        $folderLama = $this->folderFile($dokumen);
        $tahunId    = $folderLama->skema->muk_tahun_id;

        $request->merge(['nama_dokumen' => trim(preg_replace('/\s+/u', ' ', (string) $request->input('nama_dokumen')))]);
        $data = $request->validate([
            'nama_dokumen'  => ['required', 'string', 'max:255'],
            'urutan'        => ['nullable', 'integer', 'min:0', 'max:9999'],
            'muk_folder_id' => ['required', 'integer', Rule::exists('muk_folder', 'id')
                ->where(fn ($q) => $q->whereIn('muk_skema_id', MukSkema::where('muk_tahun_id', $tahunId)->select('id')))],
        ], [
            'nama_dokumen.required' => 'Nama dokumen wajib diisi.',
            'nama_dokumen.max'      => 'Nama dokumen maksimal 255 karakter.',
            'urutan.integer'        => 'Urutan harus angka.',
            'muk_folder_id.exists'  => 'Folder tujuan tidak ditemukan di tahun ini.',
        ]);

        $dokumen->update($data);
        $folder = MukFolder::with('skema.tahun')->find($data['muk_folder_id']);

        return $this->ke($folder->skema->tahun, $folder->skema, $folder)
            ->with('success', "File \"{$dokumen->nama_dokumen}\" diperbarui" . ($folder->id !== $folderLama->id ? " dan dipindah ke {$folder->skema->nama} / {$folder->nama}." : '.'));
    }

    public function fileDestroy(DokumenManajerMutu $dokumen)
    {
        $folder = $this->folderFile($dokumen);
        $path   = $dokumen->file_path;
        $dokumen->delete();
        if ($path) {
            Storage::disk(self::DISK)->delete($path);
        }
        return $this->ke($folder->skema->tahun, $folder->skema, $folder)->with('success', "File \"{$dokumen->nama_dokumen}\" dihapus.");
    }

    // ── Impor ZIP ───────────────────────────────────────────────────────

    /** Langkah 1: unggah ZIP, tampilkan apa yang akan diimpor. Belum ada yang disimpan ke direktori. */
    public function imporCek(Request $request, ImporMukService $service)
    {
        $data = $request->validate([
            'tahun' => ['required', 'integer', 'min:2000', 'max:2100'],
            'zip'   => ['required', 'file', 'extensions:zip', 'max:' . self::MAKS_ZIP_KB],
        ], [
            'tahun.required' => 'Tahun wajib diisi.',
            'tahun.integer'  => 'Tahun harus angka, mis. 2026.',
            'tahun.min'      => 'Tahun tidak valid.',
            'tahun.max'      => 'Tahun tidak valid.',
            'zip.required'   => 'Pilih file ZIP.',
            'zip.uploaded'   => 'ZIP gagal diunggah. Kemungkinan melebihi batas upload server (' . $this->batasUploadServer() . '). Pecah ZIP per skema, atau minta admin memakai command impor.',
            'zip.extensions' => 'File harus berformat .zip.',
            'zip.max'        => 'Ukuran ZIP maksimal 500 MB.',
        ]);

        $this->hapusImporLama($request);

        $path = $request->file('zip')->storeAs('manajer-mutu/impor-muk', Str::uuid() . '.zip', self::DISK);
        $zip  = new ZipArchive();
        if (! $path || $zip->open(Storage::disk(self::DISK)->path($path), ZipArchive::RDONLY) !== true) {
            $path && Storage::disk(self::DISK)->delete($path);
            return redirect()->route('manajer-mutu.muk.index')->with('error', 'File bukan ZIP yang valid atau rusak.');
        }

        $tahun = MukTahun::where('tahun', $data['tahun'])->first() ?? new MukTahun(['tahun' => (int) $data['tahun']]);
        $hasil = $service->impor($tahun, $service->dariZip($zip), coba: true);
        $zip->close();

        $token = Str::random(32);
        $request->session()->put('muk_impor', [
            'token' => $token, 'path' => $path, 'tahun' => (int) $data['tahun'],
            'nama'  => $request->file('zip')->getClientOriginalName(),
        ]);

        return view('manajer-mutu.muk.impor', [
            'hasil'     => $hasil,
            'tahun'     => (int) $data['tahun'],
            'tahunBaru' => ! $tahun->exists,
            'namaZip'   => $request->file('zip')->getClientOriginalName(),
            'token'     => $token,
        ]);
    }

    /** Langkah 2: impor ZIP yang sudah dicek. */
    public function imporProses(Request $request, ImporMukService $service)
    {
        $sesi = $request->session()->get('muk_impor');
        if (! $sesi || ! hash_equals((string) $sesi['token'], (string) $request->input('token'))
            || ! Storage::disk(self::DISK)->exists($sesi['path'])) {
            return redirect()->route('manajer-mutu.muk.index')->with('error', 'Data impor tidak ditemukan atau sudah diproses. Silakan unggah ulang ZIP-nya.');
        }

        @set_time_limit(900);
        $request->session()->forget('muk_impor');

        $zip = new ZipArchive();
        if ($zip->open(Storage::disk(self::DISK)->path($sesi['path']), ZipArchive::RDONLY) !== true) {
            Storage::disk(self::DISK)->delete($sesi['path']);
            return redirect()->route('manajer-mutu.muk.index')->with('error', 'File ZIP rusak. Silakan unggah ulang.');
        }

        $tahun = MukTahun::firstOrCreate(['tahun' => $sesi['tahun']], ['status' => DokumenManajerMutu::STATUS_BERLAKU]);
        try {
            $hasil = $service->impor($tahun, $service->dariZip($zip), coba: false, userId: $request->user()->id);
        } finally {
            $zip->close();
            Storage::disk(self::DISK)->delete($sesi['path']);
        }

        $lewat = array_values(array_filter($hasil['baris'], fn ($b) => $b['status'] === 'lewat'));
        return $this->ke($tahun)
            ->with('success', "Impor selesai: {$hasil['baru']} file baru, {$hasil['ada']} sudah ada, {$hasil['lewat']} dilewati. Skema baru: {$hasil['skema']}, folder baru: {$hasil['folder']}.")
            ->with('impor_lewat', array_slice($lewat, 0, 100));
    }

    public function imporBatal(Request $request)
    {
        $this->hapusImporLama($request);
        return redirect()->route('manajer-mutu.muk.index')->with('success', 'Impor dibatalkan. Tidak ada file yang disimpan.');
    }

    // ── Bantuan ─────────────────────────────────────────────────────────

    private function ke(?MukTahun $tahun, ?MukSkema $skema = null, ?MukFolder $folder = null)
    {
        return redirect()->route('manajer-mutu.muk.index', array_filter([
            'tahun' => $tahun?->id, 'skema' => $skema?->id, 'folder' => $folder?->id,
        ]));
    }

    private function aturanTahun(?int $kecuali = null): array
    {
        return [
            'tahun'  => ['required', 'integer', 'min:2000', 'max:2100', Rule::unique('muk_tahun', 'tahun')->ignore($kecuali)],
            'status' => ['required', Rule::in(array_keys(DokumenManajerMutu::STATUS))],
        ];
    }

    private function pesanTahun(): array
    {
        return [
            'tahun.required' => 'Tahun wajib diisi.',
            'tahun.integer'  => 'Tahun harus angka, mis. 2026.',
            'tahun.min'      => 'Tahun tidak valid.',
            'tahun.max'      => 'Tahun tidak valid.',
            'tahun.unique'   => 'Tahun ini sudah ada.',
            'status.required' => 'Status wajib dipilih.',
            'status.in'      => 'Status tidak valid.',
        ];
    }

    /** Nama skema/folder: wajib, unik di dalam induknya (tidak membedakan huruf besar/kecil). */
    private function validasiNama(Request $request, string $tabel, string $kolomInduk, int $indukId, string $label, ?int $kecuali = null): string
    {
        $nama = trim(preg_replace('/\s+/u', ' ', (string) $request->input('nama')));
        $request->merge(['nama' => $nama]);
        $request->validate([
            'nama' => ['required', 'string', 'max:255', 'not_regex:/[\/\\\\]/',
                function (string $attr, string $nilai, \Closure $fail) use ($tabel, $kolomInduk, $indukId, $kecuali, $label) {
                    $ada = DB::table($tabel)->where($kolomInduk, $indukId)->whereRaw('LOWER(nama) = ?', [mb_strtolower($nilai)])
                        ->when($kecuali, fn ($q) => $q->where('id', '!=', $kecuali))->exists();
                    if ($ada) {
                        $fail("{$label} dengan nama ini sudah ada.");
                    }
                }],
        ], [
            'nama.required'  => "Nama {$label} wajib diisi.",
            'nama.max'       => "Nama {$label} maksimal 255 karakter.",
            'nama.not_regex' => "Nama {$label} tidak boleh memakai tanda / atau \\.",
        ]);
        return $nama;
    }

    private function folderFile(DokumenManajerMutu $dokumen): MukFolder
    {
        abort_unless($dokumen->jenis === 'muk' && $dokumen->muk_folder_id, 404);
        return $dokumen->mukFolder()->with('skema.tahun')->firstOrFail();
    }

    private function namaAsli(UploadedFile $file): string
    {
        $nama = basename(str_replace('\\', '/', (string) $file->getClientOriginalName()));
        $nama = preg_replace('/[\x00-\x1F\x7F"]/u', '', $nama);
        return mb_substr($nama !== '' ? $nama : 'dokumen.' . $file->extension(), 0, 255);
    }

    private function hapusImporLama(Request $request): void
    {
        if ($lama = $request->session()->pull('muk_impor')) {
            Storage::disk(self::DISK)->delete($lama['path']);
        }
    }

    /** Batas upload efektif server (yang terkecil dari upload_max_filesize & post_max_size). */
    private function batasUploadServer(): string
    {
        $byte = fn (string $v) => (int) $v * match (strtolower(substr(trim($v), -1))) { 'g' => 1 << 30, 'm' => 1 << 20, 'k' => 1 << 10, default => 1 };
        $min = min(array_filter([$byte((string) ini_get('upload_max_filesize')), $byte((string) ini_get('post_max_size'))]) ?: [0]);
        return $min > 0 ? round($min / 1048576) . ' MB' : 'tidak diketahui';
    }
}

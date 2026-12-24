<?php

namespace App\Http\Controllers\ManajerMutu;

use App\Http\Controllers\Controller;
use App\Models\DokumenManajerMutu;
use App\Models\KategoriDokumenMutu;
use App\Models\Skema;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Throwable;

/**
 * Satu controller untuk semua Direktori SMM (Dokumen, MUK, TUK, Skema, Pedoman).
 * Jenis datang dari URL dan sudah dibatasi whereIn di routes/web.php. Perbedaan antar
 * jenis (kategori / status) dibaca dari penanda di DokumenManajerMutu::JENIS.
 */
class DokumenController extends Controller
{
    private const DISK = 'private';

    /** Tab status: berlaku (default), tidak_berlaku, semua. */
    private const TAB_STATUS = ['berlaku', 'tidak_berlaku', 'semua'];

    public function index(Request $request, string $jenis)
    {
        $info = DokumenManajerMutu::jenisInfo($jenis);

        $filter = [
            'q'           => trim((string) $request->query('q', '')),
            'kategori_id' => $info['punya_kategori'] ? (int) $request->query('kategori_id') ?: null : null,
            'dari'        => $this->tanggalValid($request->query('dari')),
            'sampai'      => $this->tanggalValid($request->query('sampai')),
        ];

        $tab = null;
        if ($info['punya_status']) {
            $tab = in_array($request->query('status'), self::TAB_STATUS, true) ? $request->query('status') : 'berlaku';
        }

        // Tab skema (khusus MUK): 'semua', id skema, atau 'tanpa' (MUK lama yang belum diberi skema).
        $skemaTab = null;
        if ($info['punya_skema']) {
            $minta    = (string) $request->query('skema', 'semua');
            $skemaTab = $minta === 'tanpa' || (ctype_digit($minta) && Skema::whereKey((int) $minta)->exists()) ? $minta : 'semua';
        }

        $totalJenis = DokumenManajerMutu::where('jenis', $jenis)->count();

        // Query dasar dengan semua filter kecuali tab skema & status (dipakai juga untuk jumlah per tab).
        $dasar = DokumenManajerMutu::where('jenis', $jenis)
            ->when($filter['q'] !== '', function ($q) use ($filter, $info) {
                $term = '%' . $filter['q'] . '%';
                $q->where(function ($w) use ($term, $info) {
                    $w->where('nama_dokumen', 'like', $term)->orWhere('file_name', 'like', $term);
                    if ($info['punya_kategori']) {
                        $w->orWhereHas('kategoriMaster', fn($k) => $k->where('nama', 'like', $term));
                    }
                });
            })
            ->when($filter['kategori_id'], fn($q) => $q->where('kategori_id', $filter['kategori_id']))
            ->when($filter['dari'], fn($q) => $q->whereDate('tanggal_dokumen', '>=', $filter['dari']))
            ->when($filter['sampai'], fn($q) => $q->whereDate('tanggal_dokumen', '<=', $filter['sampai']));

        $skemas = collect();
        $jumlahSkema = [];
        if ($info['punya_skema']) {
            $skemas = Skema::orderBy('name')->get(['id', 'code', 'name', 'is_active']);
            $jumlahSkema = (clone $dasar)->selectRaw('skema_id, COUNT(*) AS jumlah')->groupBy('skema_id')
                ->pluck('jumlah', 'skema_id')->mapWithKeys(fn ($n, $id) => [$id === null || $id === '' ? 'tanpa' : (int) $id => (int) $n])->all();
            $jumlahSkema['semua'] = array_sum($jumlahSkema);

            if ($skemaTab === 'tanpa') {
                $dasar->whereNull('skema_id');
            } elseif ($skemaTab !== 'semua') {
                $dasar->where('skema_id', (int) $skemaTab);
            }
        }

        $jumlahTab = null;
        if ($info['punya_status']) {
            $perStatus = (clone $dasar)->selectRaw('status, COUNT(*) AS jumlah')->groupBy('status')->pluck('jumlah', 'status');
            $jumlahTab = [
                'berlaku'       => (int) ($perStatus[DokumenManajerMutu::STATUS_BERLAKU] ?? 0),
                'tidak_berlaku' => (int) ($perStatus[DokumenManajerMutu::STATUS_TIDAK_BERLAKU] ?? 0),
                'semua'         => (int) $perStatus->sum(),
            ];
        }

        $dokumens = (clone $dasar)
            ->with(['kategoriMaster', 'skema'])
            ->when($tab && $tab !== 'semua', fn($q) => $q->where('status', $tab))
            ->orderByDesc('tanggal_dokumen')
            ->orderByDesc('id')
            ->get();

        return view('manajer-mutu.dokumen.index', [
            'jenis'      => $jenis,
            'info'       => $info,
            'dokumens'   => $dokumens,
            'totalJenis' => $totalJenis,
            'kategoris'  => $info['punya_kategori'] ? KategoriDokumenMutu::orderBy('nama')->get() : collect(),
            'filter'     => $filter,
            'tab'        => $tab,
            'jumlahTab'  => $jumlahTab,
            'skemaTab'    => $skemaTab,
            'skemas'      => $skemas,
            'jumlahSkema' => $jumlahSkema,
        ]);
    }

    public function store(Request $request, string $jenis)
    {
        DokumenManajerMutu::jenisInfo($jenis);
        $data = $this->validasi($request, $jenis, fileWajib: true);

        $file = $request->file('file');
        $path = $this->simpanFile($file, $jenis);
        if (!$path) {
            return $this->gagal('tambah', 'File gagal disimpan. Silakan coba lagi.');
        }

        try {
            DokumenManajerMutu::create($data + [
                'jenis'       => $jenis,
                'file_path'   => $path,
                'file_name'   => $this->namaAsli($file),
                'file_mime'   => (string) ($file->getMimeType() ?: 'application/octet-stream'),
                'file_size'   => (int) $file->getSize(),
                'uploaded_by' => $request->user()->id,
            ]);
        } catch (Throwable $e) {
            Storage::disk(self::DISK)->delete($path);
            Log::error('Gagal menyimpan dokumen manajer mutu', ['error' => $e->getMessage()]);
            return $this->gagal('tambah', 'Dokumen gagal disimpan. Silakan coba lagi.');
        }

        return redirect()->route('manajer-mutu.dokumen.index', $this->paramKembali($jenis, $data['status'] ?? null, $data['skema_id'] ?? null))
            ->with('success', "Dokumen \"{$data['nama_dokumen']}\" berhasil ditambahkan.");
    }

    public function update(Request $request, string $jenis, DokumenManajerMutu $dokumen)
    {
        $this->pastikanJenis($dokumen, $jenis);
        $data = $this->validasi($request, $jenis, fileWajib: false, editId: $dokumen->id);

        $fileLama = $dokumen->file_path;
        $pathBaru = null;

        if ($request->hasFile('file')) {
            $file     = $request->file('file');
            $pathBaru = $this->simpanFile($file, $jenis);
            if (!$pathBaru) {
                return $this->gagal('edit', 'File gagal disimpan. Silakan coba lagi.', $dokumen->id);
            }
            $data += [
                'file_path' => $pathBaru,
                'file_name' => $this->namaAsli($file),
                'file_mime' => (string) ($file->getMimeType() ?: 'application/octet-stream'),
                'file_size' => (int) $file->getSize(),
            ];
        }

        try {
            $dokumen->update($data);
        } catch (Throwable $e) {
            if ($pathBaru) {
                Storage::disk(self::DISK)->delete($pathBaru);
            }
            Log::error('Gagal memperbarui dokumen manajer mutu', ['id' => $dokumen->id, 'error' => $e->getMessage()]);
            return $this->gagal('edit', 'Dokumen gagal diperbarui. Silakan coba lagi.', $dokumen->id);
        }

        // File lama baru dihapus setelah database berhasil diperbarui.
        if ($pathBaru && $fileLama && $fileLama !== $pathBaru) {
            Storage::disk(self::DISK)->delete($fileLama);
        }

        return redirect()->route('manajer-mutu.dokumen.index', $this->paramKembali($jenis, $dokumen->status, $dokumen->skema_id))
            ->with('success', "Dokumen \"{$dokumen->nama_dokumen}\" berhasil diperbarui.");
    }

    /** Ubah cepat Berlaku / Tidak Berlaku dari tabel. */
    public function updateStatus(Request $request, string $jenis, DokumenManajerMutu $dokumen)
    {
        $this->pastikanJenis($dokumen, $jenis);
        abort_unless(DokumenManajerMutu::jenisInfo($jenis)['punya_status'], 404);

        $data = $request->validate([
            'status' => ['required', Rule::in(array_keys(DokumenManajerMutu::STATUS))],
        ], [
            'status.required' => 'Status wajib dipilih.',
            'status.in'       => 'Status tidak valid.',
        ]);

        $dokumen->update(['status' => $data['status']]);

        return redirect()->back()
            ->with('success', "Status \"{$dokumen->nama_dokumen}\" diubah menjadi {$dokumen->status_label}.");
    }

    public function destroy(string $jenis, DokumenManajerMutu $dokumen)
    {
        $this->pastikanJenis($dokumen, $jenis);

        $nama = $dokumen->nama_dokumen;
        $path = $dokumen->file_path;

        $dokumen->delete();
        if ($path) {
            Storage::disk(self::DISK)->delete($path);
        }

        return redirect()->back()->with('success', "Dokumen \"{$nama}\" berhasil dihapus.");
    }

    public function preview(string $jenis, DokumenManajerMutu $dokumen)
    {
        $this->pastikanJenis($dokumen, $jenis);
        $this->pastikanFileAda($dokumen);

        $mime = $dokumen->preview_mime;
        abort_unless($mime, 404, 'Preview tidak tersedia untuk format ini.');

        return Storage::disk(self::DISK)->response($dokumen->file_path, $dokumen->file_name, [
            'Content-Type'           => $mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control'          => 'private, no-store',
        ], 'inline');
    }

    public function download(string $jenis, DokumenManajerMutu $dokumen)
    {
        $this->pastikanJenis($dokumen, $jenis);
        $this->pastikanFileAda($dokumen);

        return Storage::disk(self::DISK)->download($dokumen->file_path, $dokumen->file_name, [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control'          => 'private, no-store',
        ]);
    }

    // ── Helper ──────────────────────────────────────────────────────────

    private function validasi(Request $request, string $jenis, bool $fileWajib, ?int $editId = null): array
    {
        $info = DokumenManajerMutu::jenisInfo($jenis);

        $request->merge(['nama_dokumen' => $this->rapikan($request->input('nama_dokumen'))]);

        $ekstensi = implode(',', DokumenManajerMutu::EKSTENSI);

        $rules = [
            'nama_dokumen'    => ['required', 'string', 'max:255'],
            'tanggal_dokumen' => ['required', 'date_format:Y-m-d'],
            'file'            => [
                $fileWajib ? 'required' : 'nullable',
                'file',
                "extensions:{$ekstensi}",
                'max:' . DokumenManajerMutu::MAKS_KB,
                // Isi file (MIME dari server, bukan dari browser) harus cocok dengan ekstensinya.
                function (string $attribute, mixed $file, \Closure $fail) {
                    if (!$file instanceof UploadedFile || !$file->isValid()) {
                        return;
                    }
                    $ext  = strtolower($file->getClientOriginalExtension());
                    $mime = strtolower((string) $file->getMimeType());
                    if (!in_array($mime, DokumenManajerMutu::MIME_PER_EKSTENSI[$ext] ?? [], true)) {
                        $fail('Isi file tidak sesuai formatnya. Gunakan PDF, Word, Excel, PowerPoint, JPG, atau PNG.');
                    }
                },
            ],
        ];
        if ($info['punya_kategori']) {
            $rules['kategori_id'] = ['required', 'integer', Rule::exists('kategori_dokumen_mutu', 'id')];
        }
        if ($info['punya_status']) {
            $rules['status'] = ['required', Rule::in(array_keys(DokumenManajerMutu::STATUS))];
        }
        if ($info['punya_skema']) {
            $rules['skema_id'] = ['required', 'integer', Rule::exists('skemas', 'id')];
        }

        $validator = validator($request->all(), $rules, [
            'nama_dokumen.required'       => 'Nama dokumen wajib diisi.',
            'nama_dokumen.max'            => 'Nama dokumen maksimal 255 karakter.',
            'kategori_id.required'        => 'Kategori wajib dipilih.',
            'kategori_id.integer'         => 'Kategori tidak valid.',
            'kategori_id.exists'          => 'Kategori tidak ditemukan. Muat ulang halaman lalu pilih lagi.',
            'status.required'             => 'Status wajib dipilih.',
            'status.in'                   => 'Status tidak valid.',
            'skema_id.required'           => 'Skema wajib dipilih.',
            'skema_id.integer'            => 'Skema tidak valid.',
            'skema_id.exists'             => 'Skema tidak ditemukan. Muat ulang halaman lalu pilih lagi.',
            'tanggal_dokumen.required'    => 'Tanggal dokumen wajib diisi.',
            'tanggal_dokumen.date_format' => 'Format tanggal dokumen tidak valid.',
            'file.required'               => 'File dokumen wajib diunggah.',
            'file.file'                   => 'File gagal diunggah. Silakan coba lagi.',
            'file.uploaded'               => 'File gagal diunggah. Pastikan ukurannya tidak lebih dari 20 MB.',
            'file.extensions'             => 'Format file tidak didukung. Gunakan PDF, Word, Excel, PowerPoint, JPG, atau PNG.',
            'file.max'                    => 'Ukuran file maksimal 20 MB.',
        ]);

        if ($validator->fails()) {
            // Simpan penanda modal agar modal yang benar terbuka lagi setelah redirect.
            $request->session()->flash('modal_gagal', $editId ? 'edit' : 'tambah');
            $request->session()->flash('modal_edit_id', $editId);
        }

        $data = $validator->validate();
        unset($data['file']);

        // Jenis tanpa kategori / status: input dari luar diabaikan, selalu null.
        $data['kategori_id'] = $info['punya_kategori'] ? (int) $data['kategori_id'] : null;
        $data['status']      = $info['punya_status'] ? $data['status'] : null;
        $data['skema_id']    = $info['punya_skema'] ? (int) $data['skema_id'] : null;

        return $data;
    }

    /** Kembali ke tab yang memuat dokumen tersebut. */
    private function paramKembali(string $jenis, ?string $status, ?int $skemaId = null): array
    {
        return array_filter(['jenis' => $jenis, 'skema' => $skemaId, 'status' => $status]);
    }

    private function rapikan(mixed $teks): ?string
    {
        if (!is_string($teks)) {
            return null;
        }
        $teks = trim(preg_replace('/\s+/u', ' ', $teks));
        return $teks === '' ? null : $teks;
    }

    /** Nama acak 40 karakter + ekstensi asli yang sudah lolos validasi. */
    private function simpanFile(UploadedFile $file, string $jenis): string|false
    {
        $nama = Str::random(40) . '.' . strtolower($file->getClientOriginalExtension());
        return $file->storeAs("manajer-mutu/{$jenis}", $nama, self::DISK);
    }

    private function namaAsli($file): string
    {
        $nama = basename(str_replace('\\', '/', (string) $file->getClientOriginalName()));
        // Buang karakter kontrol & kutip agar aman di header Content-Disposition.
        $nama = preg_replace('/[\x00-\x1F\x7F"]/u', '', $nama);
        return mb_substr($nama !== '' ? $nama : 'dokumen.' . $file->extension(), 0, 255);
    }

    private function tanggalValid(mixed $nilai): ?string
    {
        if (!is_string($nilai) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $nilai)) {
            return null;
        }
        [$y, $m, $d] = array_map('intval', explode('-', $nilai));
        return checkdate($m, $d, $y) ? $nilai : null;
    }

    private function pastikanJenis(DokumenManajerMutu $dokumen, string $jenis): void
    {
        abort_unless($dokumen->jenis === $jenis, 404);
    }

    private function pastikanFileAda(DokumenManajerMutu $dokumen): void
    {
        if ($dokumen->file_path && Storage::disk(self::DISK)->exists($dokumen->file_path)) {
            return;
        }

        Log::warning('File dokumen manajer mutu hilang dari storage', [
            'id' => $dokumen->id, 'path' => $dokumen->file_path,
        ]);

        // Halaman 404 ringkas (tanpa layout) supaya pesannya terbaca, juga di dalam iframe preview.
        throw new HttpResponseException(
            response()->view('manajer-mutu.file-hilang', ['dokumen' => $dokumen], 404)
        );
    }

    private function gagal(string $modal, string $pesan, ?int $editId = null)
    {
        return back()->withInput()
            ->with('error', $pesan)
            ->with('modal_gagal', $modal)
            ->with('modal_edit_id', $editId);
    }
}

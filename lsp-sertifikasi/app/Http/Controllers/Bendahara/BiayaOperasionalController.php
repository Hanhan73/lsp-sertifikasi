<?php

namespace App\Http\Controllers\Bendahara;

use App\Http\Controllers\Concerns\PesanGagal;
use App\Http\Controllers\Controller;
use App\Models\BiayaOperasional;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use App\Services\AuditLogger;
use App\Services\JournalService;

class BiayaOperasionalController extends Controller
{
    use PesanGagal;

    public function index(Request $request)
    {
        $query = BiayaOperasional::with(['creator', 'asesor'])->orderByDesc('tanggal')->orderByDesc('id');

        if ($request->filled('bulan')) {
            $query->whereMonth('tanggal', $request->bulan);
        }
        if ($request->filled('tahun')) {
            $query->whereYear('tanggal', $request->tahun);
        }

        $biayaList = $query->paginate(20)->withQueryString();

        $totalKeseluruhan = BiayaOperasional::when($request->filled('bulan'), fn($q) => $q->whereMonth('tanggal', $request->bulan))
            ->when($request->filled('tahun'), fn($q) => $q->whereYear('tanggal', $request->tahun))
            ->sum('total');

        $tahunList = BiayaOperasional::selectRaw('YEAR(tanggal) as tahun')
            ->distinct()->orderByDesc('tahun')->pluck('tahun');

        $asesors = \App\Models\Asesor::orderBy('nama')->get(['id', 'nama']); // ← untuk dropdown

        return view('bendahara.biaya-operasional.index', compact(
            'biayaList',
            'totalKeseluruhan',
            'tahunList',
            'asesors'
        ));
    }

    public function create()
    {
        $asesors = \App\Models\Asesor::orderBy('nama')->get(['id', 'nama']);
        return view('bendahara.biaya-operasional.create', compact('asesors'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'tanggal'         => 'required|date',
            'uraian'          => 'required|string|max:255',
            'tipe_penerima'   => 'required|in:asesor,manual',
            'asesor_id'       => 'nullable|exists:asesors,id',
            'nama_penerima'   => 'required|string|max:255',
            'tarif'           => 'required|integer|min:1|max:1000000000',
            'jumlah'          => 'required|integer|min:1|max:100000',
            'keterangan'      => 'nullable|string|max:1000',
            'bukti_transaksi' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:3072', // gambar atau PDF
            'bukti_kegiatan'  => 'nullable|image|mimes:jpg,jpeg,png|max:3072',
        ]);

        $validated['total']      = $validated['tarif'] * $validated['jumlah'];
        $validated['nomor']      = BiayaOperasional::generateNomor();
        $validated['created_by'] = auth()->id();

        // Kalau tipe manual, asesor_id di-null
        if ($request->tipe_penerima === 'manual') {
            $validated['asesor_id'] = null;
        }

        unset($validated['tipe_penerima']); // bukan kolom DB

        // File disimpan dulu; kalau data/jurnal gagal, file baru dibuang lagi.
        $fileBaru = $this->simpanBukti($request, $validated);

        try {
            // Data + jurnal dalam satu transaksi: tidak boleh ada biaya tanpa jurnal
            // (laporan keuangan membaca beban operasional dari jurnal akun 5-002).
            $biaya = DB::transaction(function () use ($validated) {
                $biaya = BiayaOperasional::create($validated);
                app(JournalService::class)->jurnalBiayaOperasional($biaya);
                return $biaya;
            });
        } catch (\Throwable $e) {
            Storage::disk('public')->delete($fileBaru);

            return back()->withInput()->with('error',
                'Biaya operasional TIDAK disimpan karena jurnal gagal dibuat. ' . $this->alasanGagal($e));
        }

        AuditLogger::log('biaya_ops.tambah', $biaya, "Tambah biaya operasional {$biaya->nomor}", $this->ringkas($biaya));

        return redirect()->route('bendahara.biaya-operasional.index')
            ->with('success', 'Biaya operasional berhasil ditambahkan dan dicatat di jurnal.');
    }

    public function edit(BiayaOperasional $biayaOperasional)
    {
        $asesors = \App\Models\Asesor::orderBy('nama')->get(['id', 'nama']);
        return view('bendahara.biaya-operasional.edit', compact('biayaOperasional', 'asesors'));
    }

    public function update(Request $request, BiayaOperasional $biayaOperasional)
    {
        $validated = $request->validate([
            'tanggal'         => 'required|date',
            'uraian'          => 'required|string|max:255',
            'tipe_penerima'   => 'required|in:asesor,manual',
            'asesor_id'       => 'nullable|exists:asesors,id',
            'nama_penerima'   => 'required|string|max:255',
            'tarif'           => 'required|integer|min:1|max:1000000000',
            'jumlah'          => 'required|integer|min:1|max:100000',
            'keterangan'      => 'nullable|string|max:1000',
            'bukti_transaksi' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:3072', // gambar atau PDF
            'bukti_kegiatan'  => 'nullable|image|mimes:jpg,jpeg,png|max:3072',
        ]);

        $validated['total'] = $validated['tarif'] * $validated['jumlah'];

        if ($request->tipe_penerima === 'manual') {
            $validated['asesor_id'] = null;
        }
        unset($validated['tipe_penerima']);

        // File lama baru dihapus setelah perubahan berhasil disimpan
        $fileLama = array_values(array_filter([
            $request->hasFile('bukti_transaksi') ? $biayaOperasional->bukti_transaksi : null,
            $request->hasFile('bukti_kegiatan') ? $biayaOperasional->bukti_kegiatan : null,
        ]));
        $fileBaru = $this->simpanBukti($request, $validated);
        $sebelum  = $this->ringkas($biayaOperasional);

        try {
            // Jurnal dibuat ulang supaya nominal & tanggal di laporan ikut perubahan.
            DB::transaction(function () use ($biayaOperasional, $validated) {
                $biayaOperasional->update($validated);
                $jurnal = app(JournalService::class);
                $jurnal->hapusJurnal(BiayaOperasional::class, $biayaOperasional->id);
                $jurnal->jurnalBiayaOperasional($biayaOperasional->fresh());
            });
        } catch (\Throwable $e) {
            Storage::disk('public')->delete($fileBaru);

            return back()->withInput()->with('error',
                'Perubahan TIDAK disimpan karena jurnal gagal diperbarui. ' . $this->alasanGagal($e));
        }

        Storage::disk('public')->delete($fileLama);
        AuditLogger::log('biaya_ops.ubah', $biayaOperasional, "Ubah biaya operasional {$biayaOperasional->nomor}", [
            'sebelum' => $sebelum,
            'sesudah' => $this->ringkas($biayaOperasional->fresh()),
        ]);

        return redirect()->route('bendahara.biaya-operasional.index')
            ->with('success', 'Biaya operasional berhasil diperbarui beserta jurnalnya.');
    }

    /**
     * Hapus biaya operasional beserta jurnalnya (supaya laporan ikut terkoreksi) dan file buktinya.
     */
    public function destroy(BiayaOperasional $biayaOperasional)
    {
        $file  = array_values(array_filter([$biayaOperasional->bukti_transaksi, $biayaOperasional->bukti_kegiatan]));
        $nomor = $biayaOperasional->nomor;
        $data  = $this->ringkas($biayaOperasional);

        DB::transaction(function () use ($biayaOperasional, &$data) {
            $data['jurnal_dihapus'] = \App\Models\JournalEntry::where('ref_type', BiayaOperasional::class)
                ->where('ref_id', $biayaOperasional->id)->pluck('nomor')->all();
            app(JournalService::class)->hapusJurnal(BiayaOperasional::class, $biayaOperasional->id);
            $biayaOperasional->delete();
        });

        Storage::disk('public')->delete($file);
        // Dicatat setelah dihapus: subjek sudah tidak ada, jadi semua nilai disimpan di properties.
        AuditLogger::log('biaya_ops.hapus', null, "Hapus biaya operasional {$nomor} beserta jurnalnya", $data);

        return redirect()->route('bendahara.biaya-operasional.index')
            ->with('success', "Biaya operasional {$nomor} beserta jurnalnya berhasil dihapus.");
    }

    /**
     * Tampilkan file bukti lewat aplikasi (tanpa storage:link / URL langsung).
     * $jenis: transaksi | kegiatan. ?download=1 untuk mengunduh.
     */
    public function bukti(Request $request, BiayaOperasional $biayaOperasional, string $jenis)
    {
        $path = match ($jenis) {
            'transaksi' => $biayaOperasional->bukti_transaksi,
            'kegiatan'  => $biayaOperasional->bukti_kegiatan,
            default     => null,
        };
        abort_unless($path, 404, 'Bukti belum diupload.');

        // File disimpan di disk "public"; data lama mungkin di public_html/storage.
        $disk = collect(['public', 'public_html'])->first(fn ($d) => rescue(fn () => Storage::disk($d)->exists($path), false, false));
        abort_unless($disk, 404, 'File bukti tidak ditemukan di server.');

        $nama = $biayaOperasional->nomor . '-' . $jenis . '.' . pathinfo($path, PATHINFO_EXTENSION);

        return $request->boolean('download')
            ? Storage::disk($disk)->download($path, $nama)
            : Storage::disk($disk)->response($path, $nama);
    }

    /** Nilai penting untuk audit log */
    private function ringkas(BiayaOperasional $b): array
    {
        return [
            'id'            => $b->id,
            'nomor'         => $b->nomor,
            'tanggal'       => $b->tanggal?->toDateString(),
            'uraian'        => $b->uraian,
            'nama_penerima' => $b->nama_penerima,
            'asesor_id'     => $b->asesor_id,
            'tarif'         => $b->tarif,
            'jumlah'        => $b->jumlah,
            'total'         => $b->total,
        ];
    }

    /**
     * Simpan file bukti yang diunggah ke $validated; kembalikan daftar path baru (untuk dibuang bila gagal).
     */
    private function simpanBukti(Request $request, array &$validated): array
    {
        $baru = [];
        foreach (['bukti_transaksi' => 'transaksi', 'bukti_kegiatan' => 'kegiatan'] as $field => $folder) {
            if ($request->hasFile($field)) {
                $validated[$field] = $baru[] = $request->file($field)->store("biaya-operasional/{$folder}", 'public');
            }
        }

        return $baru;
    }
}

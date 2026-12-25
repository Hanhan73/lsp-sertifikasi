<?php

namespace App\Http\Controllers\Bendahara;

use App\Http\Controllers\Concerns\PesanGagal;
use App\Http\Controllers\Controller;
use App\Models\Asesor;
use App\Models\HonorPayment;
use App\Models\Schedule;
use App\Models\Skema;
use App\Models\Tuk;
use App\Services\AuditLogger;
use App\Services\JournalService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Honor asesor yang SUDAH dibayar sebelum sistem dipakai.
 * Dicatat bendahara dan langsung berstatus "dikonfirmasi". Isinya (tanggal, skema, TUK,
 * jumlah asesi, tarif, uang harian) diisi dan bisa diubah bendahara; jadwal di sistem opsional.
 * Jurnal sama dengan honor biasa (pengakuan beban + pelunasan), kecuali bendahara
 * memilih tidak mencatat ke jurnal (misalnya sudah masuk saldo awal).
 */
class HonorHistorisController extends Controller
{
    use PesanGagal;

    private const MAKS_RUPIAH = 100_000_000;

    public function create(Request $request)
    {
        $asesor = $request->filled('asesor') ? Asesor::find($request->integer('asesor')) : null;

        return view('bendahara.honor.historis', $this->dataForm($asesor, null) + [
            'honor' => null,
            'rows'  => old('rows') ?: [[]],
            'nomorSaran' => HonorPayment::generateNomor(),
        ]);
    }

    public function store(Request $request)
    {
        $request->validate(['asesor_id' => 'required|exists:asesors,id'], [
            'asesor_id.required' => 'Pilih asesor.',
        ]);
        $asesor = Asesor::findOrFail($request->integer('asesor_id'));
        [$header, $rows] = $this->validasi($request, $asesor, null);

        $path = $request->file('bukti_transfer')?->store('honor/bukti-transfer/historis', 'private');

        try {
            $honor = DB::transaction(function () use ($asesor, $header, $rows, $path, $request) {
                $honor = HonorPayment::create([
                    'asesor_id'           => $asesor->id,
                    'nomor_kwitansi'      => $header['nomor_kwitansi'],
                    'tanggal_kwitansi'    => $header['tanggal_kwitansi'],
                    'total'               => collect($rows)->sum(fn ($r) => $r['subtotal'] + $r['uang_harian']),
                    'status'              => 'dikonfirmasi',
                    'is_historis'         => true,
                    'catatan'             => $header['catatan'],
                    'bukti_transfer_path' => $path,
                    'bukti_transfer_name' => $path ? $request->file('bukti_transfer')->getClientOriginalName() : null,
                    'dibayar_at'          => $header['tanggal_bayar'],
                    'dibayar_oleh'        => Auth::id(),
                    'dikonfirmasi_at'     => $header['tanggal_bayar'],
                    'dibuat_oleh'         => Auth::id(),
                ]);

                foreach ($rows as $r) {
                    $honor->details()->create($r);
                }

                if ($header['catat_jurnal']) {
                    $this->buatJurnal($honor);
                }

                AuditLogger::logWajib('honor.historis.buat', $honor,
                    "Catat honor sebelum sistem {$honor->nomor_kwitansi} untuk {$asesor->nama}", [
                        'total'        => (float) $honor->total,
                        'catat_jurnal' => $header['catat_jurnal'],
                        'rincian'      => $rows,
                    ]);

                return $honor;
            });
        } catch (\Exception $e) {
            if ($path) {
                Storage::disk('private')->delete($path);
            }
            return back()->withInput()->with('error', 'Honor TIDAK disimpan. ' . $this->alasanGagal($e));
        }

        return redirect()->route('bendahara.honor.payment.show', $honor)
            ->with('success', 'Honor sebelum sistem berhasil dicatat dengan status Dikonfirmasi.');
    }

    public function edit(HonorPayment $honor)
    {
        abort_unless($honor->is_historis, 404);
        $honor->load(['asesor', 'details.schedule']);

        $rows = old('rows') ?: $honor->details->map(fn ($d) => [
            'schedule_id'          => $d->schedule_id,
            'tanggal_asesmen'      => $d->tanggal_label?->toDateString(),
            'skema_nama'           => $d->skema_label === '-' ? '' : $d->skema_label,
            'tuk_nama'             => $d->tuk_label === '-' ? '' : $d->tuk_label,
            'jumlah_asesi'         => $d->jumlah_asesi,
            'honor_per_asesi'      => $d->honor_per_asesi,
            'uang_harian_per_hari' => $d->uang_harian_per_hari,
            'uang_harian_hari'     => $d->uang_harian_hari,
        ])->all();

        return view('bendahara.honor.historis', $this->dataForm($honor->asesor, $honor) + [
            'honor'      => $honor,
            'rows'       => $rows,
            'nomorSaran' => $honor->nomor_kwitansi,
        ]);
    }

    public function update(Request $request, HonorPayment $honor)
    {
        abort_unless($honor->is_historis, 404);
        [$header, $rows] = $this->validasi($request, $honor->asesor, $honor);

        $fileBaru = $request->file('bukti_transfer');
        $path     = $fileBaru?->store('honor/bukti-transfer/historis', 'private');
        $fileLama = $honor->bukti_transfer_path;
        $hapusBukti = !$path && $request->boolean('hapus_bukti');

        try {
            DB::transaction(function () use ($honor, $header, $rows, $path, $fileBaru, $hapusBukti) {
                $honor  = HonorPayment::lockForUpdate()->findOrFail($honor->id);
                $sebelum = [
                    'total'   => (float) $honor->total,
                    'rincian' => $honor->details()->get()->toArray(),
                ];

                // Jurnal lama dihapus lalu dibuat ulang mengikuti isian baru
                $jurnal = app(JournalService::class);
                $jurnal->hapusJurnal(HonorPayment::class . '_dibuat', $honor->id);
                $jurnal->hapusJurnal(HonorPayment::class, $honor->id);

                $honor->details()->delete();
                foreach ($rows as $r) {
                    $honor->details()->create($r);
                }

                $data = [
                    'nomor_kwitansi'   => $header['nomor_kwitansi'],
                    'tanggal_kwitansi' => $header['tanggal_kwitansi'],
                    'total'            => collect($rows)->sum(fn ($r) => $r['subtotal'] + $r['uang_harian']),
                    'catatan'          => $header['catatan'],
                    'dibayar_at'       => $header['tanggal_bayar'],
                    'dikonfirmasi_at'  => $header['tanggal_bayar'],
                ];
                if ($path) {
                    $data['bukti_transfer_path'] = $path;
                    $data['bukti_transfer_name'] = $fileBaru->getClientOriginalName();
                } elseif ($hapusBukti) {
                    $data['bukti_transfer_path'] = null;
                    $data['bukti_transfer_name'] = null;
                }
                $honor->update($data);

                if ($header['catat_jurnal']) {
                    $this->buatJurnal($honor->fresh());
                }

                AuditLogger::logWajib('honor.historis.ubah', $honor,
                    "Ubah honor sebelum sistem {$honor->nomor_kwitansi}", [
                        'sebelum'      => $sebelum,
                        'total_baru'   => (float) $honor->total,
                        'catat_jurnal' => $header['catat_jurnal'],
                        'rincian_baru' => $rows,
                    ]);
            });
        } catch (\Exception $e) {
            if ($path) {
                Storage::disk('private')->delete($path);
            }
            return back()->withInput()->with('error', 'Perubahan TIDAK disimpan. ' . $this->alasanGagal($e));
        }

        // File lama dibuang setelah perubahan tersimpan
        if ($fileLama && ($path || $hapusBukti)) {
            Storage::disk('private')->delete($fileLama);
        }

        return redirect()->route('bendahara.honor.payment.show', $honor)
            ->with('success', 'Honor sebelum sistem berhasil diperbarui.');
    }

    // ── Helpers ──────────────────────────────────────────────────────────────

    private function buatJurnal(HonorPayment $honor): void
    {
        $honor->loadMissing('asesor');
        $jurnal = app(JournalService::class);
        $jurnal->jurnalHonorDibuat($honor, $honor->tanggal_kwitansi->toDateString());
        $jurnal->jurnalHonorDibayar($honor);
    }

    /** Data pendukung form: daftar asesor, jadwal asesor (opsional), saran skema & TUK */
    private function dataForm(?Asesor $asesor, ?HonorPayment $honor): array
    {
        $jadwal = collect();
        if ($asesor) {
            $jadwal = Schedule::where('asesor_id', $asesor->id)
                ->where(function ($q) use ($honor) {
                    $q->whereDoesntHave('honorPaymentDetails', fn ($d) => $d->whereHas('honorPayment',
                        fn ($h) => $h->whereIn('status', ['menunggu_pembayaran', 'sudah_dibayar', 'dikonfirmasi'])));
                    if ($honor) {
                        $q->orWhereHas('honorPaymentDetails', fn ($d) => $d->where('honor_payment_id', $honor->id));
                    }
                })
                ->with(['skema', 'tuk'])
                ->withCount('asesmens')
                ->orderByDesc('assessment_date')
                ->get();
        }

        return [
            'asesor'     => $asesor,
            'asesors'    => Asesor::orderBy('nama')->get(['id', 'nama', 'no_reg_met']),
            'jadwal'     => $jadwal,
            'skemaNama'  => Skema::orderBy('name')->pluck('name')->unique()->values(),
            'tukNama'    => Tuk::orderBy('name')->pluck('name')->unique()->values(),
            'adaJurnal'  => $honor ? \App\Models\JournalEntry::existsFor(HonorPayment::class . '_dibuat', $honor->id) : true,
        ];
    }

    /**
     * Validasi isian form. Hasil: [header, rows] dengan rows siap disimpan ke honor_payment_details.
     *
     * @throws ValidationException
     */
    private function validasi(Request $request, Asesor $asesor, ?HonorPayment $honor): array
    {
        // Rupiah boleh diketik "500.000" → buang selain angka sebelum divalidasi
        $rows = collect((array) $request->input('rows', []))
            ->map(function ($r) {
                $r = (array) $r;
                foreach (['honor_per_asesi', 'uang_harian_per_hari'] as $k) {
                    $r[$k] = preg_replace('/\D/', '', (string) ($r[$k] ?? ''));
                }
                return $r;
            })
            // Baris yang benar-benar kosong diabaikan
            ->reject(fn ($r) => blank($r['schedule_id'] ?? null) && blank($r['skema_nama'] ?? null)
                && blank($r['jumlah_asesi'] ?? null) && blank($r['honor_per_asesi'] ?? null))
            ->values()
            ->all();
        $request->merge(['rows' => $rows]);

        $maxHari = (int) config('honor.uang_harian_max_hari', 31);

        $jadwalBoleh = Schedule::where('asesor_id', $asesor->id)
            ->whereDoesntHave('honorPaymentDetails', fn ($d) => $d
                ->when($honor, fn ($q) => $q->where('honor_payment_id', '!=', $honor->id))
                ->whereHas('honorPayment', fn ($h) => $h->whereIn('status', ['menunggu_pembayaran', 'sudah_dibayar', 'dikonfirmasi'])))
            ->pluck('id')->all();

        $data = $request->validate([
            'nomor_kwitansi'   => ['required', 'string', 'max:100',
                Rule::unique('honor_payments', 'nomor_kwitansi')->ignore($honor?->id)],
            'tanggal_kwitansi' => 'required|date',
            'tanggal_bayar'    => 'required|date|after_or_equal:tanggal_kwitansi',
            'catatan'          => 'nullable|string|max:1000',
            'catat_jurnal'     => 'nullable|boolean',
            'bukti_transfer'   => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',
            'rows'                        => 'required|array|min:1|max:50',
            'rows.*.schedule_id'          => ['nullable', 'integer', 'distinct', Rule::in($jadwalBoleh)],
            'rows.*.tanggal_asesmen'      => 'required|date',
            'rows.*.skema_nama'           => 'required|string|max:255',
            'rows.*.tuk_nama'             => 'nullable|string|max:255',
            'rows.*.jumlah_asesi'         => 'required|integer|min:1|max:1000',
            'rows.*.honor_per_asesi'      => 'required|integer|min:0|max:' . self::MAKS_RUPIAH,
            'rows.*.uang_harian_per_hari' => 'nullable|integer|min:0|max:' . self::MAKS_RUPIAH,
            'rows.*.uang_harian_hari'     => "nullable|integer|min:1|max:{$maxHari}",
        ], [
            'nomor_kwitansi.required'   => 'Nomor kwitansi wajib diisi.',
            'nomor_kwitansi.unique'     => 'Nomor kwitansi sudah dipakai kwitansi lain.',
            'tanggal_kwitansi.required' => 'Tanggal kwitansi wajib diisi.',
            'tanggal_bayar.required'    => 'Tanggal dibayar wajib diisi.',
            'tanggal_bayar.after_or_equal' => 'Tanggal dibayar tidak boleh sebelum tanggal kwitansi.',
            'bukti_transfer.mimes'      => 'Format bukti harus jpg, png, atau pdf.',
            'bukti_transfer.max'        => 'Ukuran bukti maksimal 5MB.',
            'rows.required'             => 'Isi minimal 1 baris asesmen.',
            'rows.min'                  => 'Isi minimal 1 baris asesmen.',
            'rows.*.schedule_id.in'     => 'Jadwal ini bukan milik asesor atau sudah masuk kwitansi honor lain.',
            'rows.*.schedule_id.distinct' => 'Jadwal yang sama dipilih lebih dari sekali.',
            'rows.*.tanggal_asesmen.required' => 'Tanggal asesmen wajib diisi.',
            'rows.*.skema_nama.required'      => 'Skema wajib diisi.',
            'rows.*.jumlah_asesi.required'    => 'Jumlah asesi wajib diisi.',
            'rows.*.jumlah_asesi.min'         => 'Jumlah asesi minimal 1.',
            'rows.*.honor_per_asesi.required' => 'Honor per asesi wajib diisi.',
            'rows.*.uang_harian_hari.max'     => "Jumlah hari uang harian maksimal {$maxHari}.",
        ]);

        $hasil = [];
        foreach ($data['rows'] as $r) {
            $perHari = (int) ($r['uang_harian_per_hari'] ?? 0);
            $hari    = $perHari > 0 ? (int) ($r['uang_harian_hari'] ?? 1) : null;

            $hasil[] = [
                'schedule_id'          => filled($r['schedule_id'] ?? null) ? (int) $r['schedule_id'] : null,
                'tanggal_asesmen'      => $r['tanggal_asesmen'],
                'skema_nama'           => trim($r['skema_nama']),
                'tuk_nama'             => filled($r['tuk_nama'] ?? null) ? trim($r['tuk_nama']) : null,
                'jumlah_asesi'         => (int) $r['jumlah_asesi'],
                'honor_per_asesi'      => (int) $r['honor_per_asesi'],
                'subtotal'             => (int) $r['jumlah_asesi'] * (int) $r['honor_per_asesi'],
                'uang_harian_per_hari' => $perHari > 0 ? $perHari : null,
                'uang_harian_hari'     => $hari,
                'uang_harian'          => $perHari > 0 ? $perHari * $hari : 0,
            ];
        }

        if (collect($hasil)->sum(fn ($r) => $r['subtotal'] + $r['uang_harian']) <= 0) {
            throw ValidationException::withMessages(['rows' => 'Total honor harus lebih dari Rp 0.']);
        }

        return [[
            'nomor_kwitansi'   => trim($data['nomor_kwitansi']),
            'tanggal_kwitansi' => $data['tanggal_kwitansi'],
            'tanggal_bayar'    => $data['tanggal_bayar'],
            'catatan'          => $data['catatan'] ?? null,
            'catat_jurnal'     => $request->boolean('catat_jurnal'),
        ], $hasil];
    }
}

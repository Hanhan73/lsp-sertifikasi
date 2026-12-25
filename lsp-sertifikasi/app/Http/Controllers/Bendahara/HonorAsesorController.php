<?php

namespace App\Http\Controllers\Bendahara;

use App\Http\Controllers\Concerns\PesanGagal;
use App\Http\Controllers\Controller;
use App\Models\Asesor;
use App\Models\HonorPayment;
use App\Models\HonorPaymentDetail;
use App\Models\OtherReceivable;
use App\Models\Schedule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use App\Services\JournalService;


class HonorAsesorController extends Controller
{
    use PesanGagal;

    private const TANPA_UANG_HARIAN = [
        'uang_harian_per_hari' => null,
        'uang_harian_hari'     => null,
        'uang_harian'          => 0,
    ];

    /**
     * List asesor yang punya berita acara (jadwal selesai).
     */
    public function index()
{
    $asesors = Asesor::whereHas('schedules', function ($q) {
        $q->siapHonor();
    })
        ->with([
            'schedules' => function ($q) {
                $q->siapHonor()
                    ->with(['skema', 'tuk', 'beritaAcara']);
            },
        ])
        ->orderBy('nama')
        ->get();

    $allHonors = HonorPayment::with(['asesor', 'details'])->get();

    // Semua schedule_id yang SUDAH masuk ke kwitansi yang masih aktif
    // (menunggu_pembayaran / sudah_dibayar / dikonfirmasi) — dipakai untuk
    // menghitung jadwal per asesor yang belum dibuatkan kwitansi sama sekali.
    $scheduleIdsSudahKwitansi = HonorPaymentDetail::whereHas('honorPayment', function ($q) {
        $q->whereIn('status', ['menunggu_pembayaran', 'sudah_dibayar', 'dikonfirmasi']);
    })->pluck('schedule_id')->unique();

    // Tempel jumlah "jadwal belum dibuat kwitansi" langsung ke tiap asesor,
    // supaya bisa dipakai di blade tanpa query tambahan per baris tabel.
    foreach ($asesors as $asesor) {
        $eligibleIds = $asesor->schedules->pluck('id');
        $asesor->jadwal_belum_dibuat = $eligibleIds->diff($scheduleIdsSudahKwitansi)->count();
    }

    $belumDibuatCount = $asesors->sum('jadwal_belum_dibuat');

    $rekapStats = [
        'total_honor'           => $allHonors->count(),
        'total_asesor_honor'    => $allHonors->pluck('asesor_id')->unique()->count(),
        'total_nominal'         => $allHonors->sum('total'),
        'belum_dibuat_count'    => $belumDibuatCount,
        'belum_dibayar_count'   => $allHonors->where('status', 'menunggu_pembayaran')->count(),
        'belum_dibayar_nominal' => $allHonors->where('status', 'menunggu_pembayaran')->sum('total'),
        'sudah_dibayar_count'   => $allHonors->whereIn('status', ['sudah_dibayar', 'dikonfirmasi'])->count(),
        'sudah_dibayar_nominal' => $allHonors->whereIn('status', ['sudah_dibayar', 'dikonfirmasi'])->sum('total'),
        'dikonfirmasi_count'    => $allHonors->where('status', 'dikonfirmasi')->count(),
        'dikonfirmasi_nominal'  => $allHonors->where('status', 'dikonfirmasi')->sum('total'),
        'per_asesor'            => $allHonors->groupBy('asesor_id')->map(function ($honors) use ($asesors) {
            $asesor = $honors->first()->asesor;
            $asesorObj = $asesor ? $asesors->firstWhere('id', $asesor->id) : null;
            return [
                'asesor_id'           => $asesor?->id,
                'nama'                => $asesor?->nama ?? '-',
                'no_reg_met'          => $asesor?->no_reg_met ?? '-',
                'total_kwitansi'      => $honors->count(),
                'menunggu'            => $honors->where('status', 'menunggu_pembayaran')->count(),
                'sudah_dibayar'       => $honors->whereIn('status', ['sudah_dibayar', 'dikonfirmasi'])->count(),
                'dikonfirmasi'        => $honors->where('status', 'dikonfirmasi')->count(),
                'total_nominal'       => $honors->sum('total'),
                'dibayar_nominal'     => $honors->whereIn('status', ['sudah_dibayar', 'dikonfirmasi'])->sum('total'),
                'menunggu_nominal'    => $honors->where('status', 'menunggu_pembayaran')->sum('total'),
                'jadwal_belum_dibuat' => $asesorObj->jadwal_belum_dibuat ?? 0,
            ];
        })->sortByDesc('total_nominal')->values(),
    ];

    return view('bendahara.honor.index', compact('asesors', 'rekapStats'));
}

    /**
     * Detail asesor: list jadwal yang bisa dipilih untuk dibayar.
     */
    public function show(Asesor $asesor)
    {
        $asesor->load('rekenings');

        $jadwalTersedia = Schedule::where('asesor_id', $asesor->id)
            ->siapHonor()
            ->whereDoesntHave('honorPaymentDetails', function ($q) {
                $q->whereHas('honorPayment', function ($q2) {
                    $q2->whereIn('status', ['menunggu_pembayaran', 'sudah_dibayar', 'dikonfirmasi']);
                });
            })
            ->with(['skema.honorTiers', 'tuk', 'beritaAcara', 'asesmens'])
            ->orderBy('assessment_date')
            ->get();

        $riwayat = HonorPayment::where('asesor_id', $asesor->id)
            ->with(['details.schedule.skema', 'details.schedule.tuk'])
            ->latest()
            ->get();

        return view('bendahara.honor.show', compact('asesor', 'jadwalTersedia', 'riwayat'));
    }

    public function store(Request $request, Asesor $asesor)
    {
        $request->validate([
            'schedule_ids'   => 'required|array|min:1',
            'schedule_ids.*' => 'required|exists:schedules,id',
        ], [
            'schedule_ids.required' => 'Pilih minimal 1 jadwal.',
            'schedule_ids.min'      => 'Pilih minimal 1 jadwal.',
        ]);

        // Uang harian opsional per jadwal (dicentang bendahara) — divalidasi sebelum transaksi
        $uangHarian = $this->uangHarianDari($request, array_map('intval', $request->schedule_ids));

        DB::beginTransaction();
        try {
            $schedules = Schedule::whereIn('id', $request->schedule_ids)
                ->where('asesor_id', $asesor->id)
                ->siapHonor()
                ->with(['skema.honorTiers', 'asesmens'])
                ->get();

            abort_if($schedules->isEmpty(), 422, 'Tidak ada jadwal valid yang dipilih.');

            $details      = [];
            $total        = 0;
            $tierIds      = $request->input('tier_ids', []);
            $honorAmounts = $request->input('honor_amounts', []);

            foreach ($schedules as $schedule) {
                $jumlahAsesi   = $schedule->asesmens()->count();
                $honorPerAsesi = 0;

                $tierId = $tierIds[$schedule->id] ?? null;
                if ($tierId) {
                    $tier = $schedule->skema->honorTiers->firstWhere('id', (int) $tierId);
                    if ($tier) $honorPerAsesi = $tier->amount;
                }

                if (!$honorPerAsesi && isset($honorAmounts[$schedule->id])) {
                    $honorPerAsesi = (int) str_replace(['.', ','], '', $honorAmounts[$schedule->id]);
                }

                if (!$honorPerAsesi) {
                    $defaultTier = $schedule->skema->honorTiers->firstWhere('is_default', true)
                        ?? $schedule->skema->honorTiers->first();
                    if ($defaultTier) {
                        $honorPerAsesi = $defaultTier->amount;
                    } else {
                        $honorPerAsesi = $schedule->skema->honor_per_asesi ?? 0;
                    }
                }

                $subtotal  = $jumlahAsesi * $honorPerAsesi;
                $harian    = $uangHarian[$schedule->id] ?? self::TANPA_UANG_HARIAN;
                $total    += $subtotal + $harian['uang_harian'];

                $details[] = [
                    'schedule_id'     => $schedule->id,
                    'jumlah_asesi'    => $jumlahAsesi,
                    'honor_per_asesi' => $honorPerAsesi,
                    'subtotal'        => $subtotal,
                ] + $harian;
            }

            $honor = HonorPayment::create([
                'asesor_id'        => $asesor->id,
                'nomor_kwitansi'   => HonorPayment::generateNomor(),
                'tanggal_kwitansi' => now()->toDateString(),
                'total'            => $total,
                'status'           => 'menunggu_pembayaran',
                'dibuat_oleh'      => Auth::id(),
            ]);

            foreach ($details as $d) {
                HonorPaymentDetail::create(array_merge(['honor_payment_id' => $honor->id], $d));
            }

            // Setelah detail tersimpan: jurnal membaca uang harian dari detail.
            // Jurnal gagal → kwitansi ikut dibatalkan (tidak boleh ada kwitansi tanpa jurnal).
            app(JournalService::class)->jurnalHonorDibuat($honor->fresh(['asesor']));

            DB::commit();
            \App\Services\AuditLogger::log('honor.bayar', $honor, "Buat kwitansi honor asesor #{$honor->asesor_id}", ['total' => $honor->total]);

            return redirect()
                ->route('bendahara.honor.payment.show', $honor)
                ->with('success', 'Kwitansi honor berhasil dibuat.');
        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', 'Kwitansi TIDAK dibuat. ' . $this->alasanGagal($e));
        }
    }

    /**
     * Detail 1 honor payment.
     */
    public function showPayment(HonorPayment $honor)
    {
        $honor->load([
            'asesor.user',
            'asesor.rekenings',
            'details.schedule.skema',
            'details.schedule.tuk',
            'details.schedule.asesmens',
            'details.schedule.beritaAcara',
            'dibuatOleh',
            'dibayarOleh',
            'deductionReceivable',
        ]);

        // Hutang aktif milik asesor ini untuk form cicilan
        $hutangAsesor = OtherReceivable::where('asesor_id', $honor->asesor_id)
            ->whereIn('status', ['outstanding', 'cicilan'])
            ->where('jenis', 'pinjaman')
            ->orderByDesc('tanggal')
            ->get();


        $coaOptions = \App\Models\ChartOfAccount::where('tipe', 'aset')
            ->where('is_active', true)
            ->orderBy('kode')
            ->get();

        return view('bendahara.honor.payment', compact('honor', 'hutangAsesor', 'coaOptions'));
    }

    /**
     * Ubah uang harian kwitansi yang masih menunggu pembayaran (belum ada bukti & belum ada potongan).
     * Total kwitansi dihitung ulang dan jurnal pengakuan beban dibuat ulang mengikuti total baru.
     */
    public function updateUangHarian(Request $request, HonorPayment $honor)
    {
        if (!$honor->can_edit_uang_harian) {
            return back()->with('error', 'Uang harian hanya bisa diubah selama kwitansi masih menunggu pembayaran, '
                . 'belum ada bukti transfer, dan belum ada potongan cicilan.');
        }

        $details    = $honor->details()->get();
        $uangHarian = $this->uangHarianDari($request, $details->pluck('schedule_id')->all(), 'edit_uang_harian');

        try {
            DB::transaction(function () use ($honor, $details, $uangHarian) {
                foreach ($details as $detail) {
                    $detail->update($uangHarian[$detail->schedule_id] ?? self::TANPA_UANG_HARIAN);
                }

                $totalLama = (float) $honor->total;
                $honor->update(['total' => $details->sum(fn ($d) => (int) $d->subtotal + (int) $d->uang_harian)]);

                // Jurnal pengakuan beban ikut total baru: hapus yang lama, buat ulang.
                $refType = HonorPayment::class . '_dibuat';
                $entries = \App\Models\JournalEntry::where('ref_type', $refType)->where('ref_id', $honor->id)->pluck('id');
                \App\Models\JournalEntryLine::whereIn('journal_entry_id', $entries)->delete();
                \App\Models\JournalEntry::whereIn('id', $entries)->delete();

                // Tetap di tanggal kwitansi, bukan tanggal edit. Gagal → semua perubahan dibatalkan.
                app(JournalService::class)->jurnalHonorDibuat($honor->fresh(['asesor']), $honor->tanggal_kwitansi?->toDateString());

                \App\Services\AuditLogger::log('honor.uang_harian', $honor, "Ubah uang harian kwitansi {$honor->nomor_kwitansi}", [
                    'total_lama' => $totalLama,
                    'total_baru' => (float) $honor->total,
                ]);
            });
        } catch (\Exception $e) {
            return back()->with('error', 'Uang harian TIDAK diubah. ' . $this->alasanGagal($e));
        }

        return redirect()
            ->route('bendahara.honor.payment.show', $honor)
            ->with('success', 'Uang harian berhasil diperbarui. Total kwitansi kini Rp '
                . number_format((float) $honor->fresh()->total, 0, ',', '.') . '.');
    }

    /**
     * Baca isian uang harian per jadwal dari request:
     *   uang_harian[{schedule_id}]          = 1 jika dicentang
     *   uang_harian_per_hari[{schedule_id}] = nominal per hari (boleh berformat "500.000")
     *   uang_harian_hari[{schedule_id}]     = jumlah hari (1–max)
     * Hasil: [schedule_id => ['uang_harian_per_hari', 'uang_harian_hari', 'uang_harian']] hanya untuk yang dicentang.
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    private function uangHarianDari(Request $request, array $scheduleIds, ?string $errorBag = null): array
    {
        $dicentang = (array) $request->input('uang_harian', []);
        $perHari   = (array) $request->input('uang_harian_per_hari', []);
        $hari      = (array) $request->input('uang_harian_hari', []);
        $maxHari   = (int) config('honor.uang_harian_max_hari', 31);

        $hasil  = [];
        $errors = [];

        foreach ($scheduleIds as $id) {
            if (empty($dicentang[$id])) {
                continue;
            }

            $nominalRaw = preg_replace('/\D/', '', (string) ($perHari[$id] ?? ''));
            $nominal    = $nominalRaw === '' ? 0 : (int) $nominalRaw;
            $jumlahHari = filter_var($hari[$id] ?? 1, FILTER_VALIDATE_INT);

            if ($nominal < 1 || $nominal > 100_000_000) {
                $errors["uang_harian_per_hari.{$id}"] = 'Nominal uang harian wajib diisi (Rp 1 – Rp 100.000.000).';
                continue;
            }
            if ($jumlahHari === false || $jumlahHari < 1 || $jumlahHari > $maxHari) {
                $errors["uang_harian_hari.{$id}"] = "Jumlah hari uang harian harus 1–{$maxHari}.";
                continue;
            }

            $hasil[$id] = [
                'uang_harian_per_hari' => $nominal,
                'uang_harian_hari'     => $jumlahHari,
                'uang_harian'          => $nominal * $jumlahHari,
            ];
        }

        if ($errors) {
            $e = \Illuminate\Validation\ValidationException::withMessages($errors);
            throw $errorBag ? $e->errorBag($errorBag) : $e;
        }

        return $hasil;
    }

    /**
     * Upload bukti transfer → status jadi sudah_dibayar.
     * Mendukung: upload pertama, ganti bukti, dan cicilan hutang opsional.
     */
    public function uploadBukti(Request $request, HonorPayment $honor)
    {
        // Hanya block kalau masih menunggu tapi tidak ada bukti (harusnya tidak mungkin terjadi)
        // Semua status selain menunggu_pembayaran boleh ganti bukti
        if ($honor->isMenunggu() && $honor->bukti_transfer_path) {
            // edge case: menunggu tapi ada bukti — ini state invalid, izinkan saja
        }

        $request->validate([
            'bukti_transfer'          => 'required|file|mimes:jpg,jpeg,png,pdf|max:5120',
            'deduction_receivable_id' => 'nullable|exists:other_receivables,id',
            'deduction_amount'        => 'nullable|numeric|min:1000',
            'deduction_note'          => 'nullable|string|max:500',
        ], [
            'bukti_transfer.required' => 'File bukti transfer wajib diupload.',
            'bukti_transfer.mimes'    => 'Format file harus jpg, png, atau pdf.',
            'bukti_transfer.max'      => 'Ukuran file maksimal 5MB.',
            'deduction_amount.min'    => 'Nominal cicilan minimal Rp 1.000.',
        ]);

        // Validasi deduction
        if ($request->filled('deduction_receivable_id') && $request->filled('deduction_amount')) {
            $receivable = \App\Models\OtherReceivable::find($request->deduction_receivable_id);
            if ($receivable) {
                if ($request->deduction_amount > $receivable->sisa) {
                    return back()->withErrors([
                        'deduction_amount' => 'Nominal cicilan melebihi sisa hutang (Rp ' .
                            number_format($receivable->sisa, 0, ',', '.') . ').',
                    ])->withInput();
                }
                // Nominal cicilan BOLEH sama dengan total honor, hanya tidak boleh melebihi.
                if ($request->deduction_amount > $honor->total) {
                    return back()->withErrors([
                        'deduction_amount' => 'Nominal cicilan tidak boleh melebihi total honor.',
                    ])->withInput();
                }
            }
        }

        $adaCicilanBaru = $request->filled('deduction_receivable_id') && $request->filled('deduction_amount');
        if ($adaCicilanBaru && $honor->deduction_receivable_id) {
            // Cicilan sudah dipotong dari honor ini; memotong lagi akan menggandakan pelunasan hutang.
            return back()->withErrors([
                'deduction_amount' => 'Kwitansi ini sudah punya potongan cicilan. Ganti bukti tanpa mengisi cicilan.',
            ])->withInput();
        }

        $file = $request->file('bukti_transfer');
        $path = $file->store("honor/bukti-transfer/{$honor->id}", 'private');

        \DB::beginTransaction();
        try {
            // Kunci baris & periksa ulang: dua upload bersamaan tidak boleh sama-sama "upload pertama"
            // atau sama-sama memotong cicilan.
            $honor = HonorPayment::lockForUpdate()->findOrFail($honor->id);
            if ($adaCicilanBaru && $honor->deduction_receivable_id) {
                throw new \RuntimeException('Kwitansi ini sudah punya potongan cicilan. Ganti bukti tanpa mengisi cicilan.');
            }
            $pertama  = $honor->isMenunggu();
            $fileLama = $honor->bukti_transfer_path;

            $updateData = [
                'bukti_transfer_path' => $path,
                'bukti_transfer_name' => $file->getClientOriginalName(),
            ];

            // Kalau masih menunggu → ubah ke sudah_dibayar + catat waktu bayar.
            // Kalau sudah_dibayar/dikonfirmasi → status tidak diubah, hanya file bukti.
            if ($pertama) {
                $updateData['status']       = 'sudah_dibayar';
                $updateData['dibayar_at']   = now();
                $updateData['dibayar_oleh'] = \Auth::id();
            }

            $receivable = null;
            if ($adaCicilanBaru) {
                $updateData['deduction_receivable_id'] = $request->deduction_receivable_id;
                $updateData['deduction_amount']        = $request->deduction_amount;
                $updateData['deduction_note']          = $request->deduction_note;

                $receivable = \App\Models\OtherReceivable::lockForUpdate()->find($request->deduction_receivable_id);
                if ($receivable) {
                    if ((float) $request->deduction_amount > (float) $receivable->sisa) {
                        throw new \RuntimeException('Nominal cicilan melebihi sisa hutang (Rp '
                            . number_format($receivable->sisa, 0, ',', '.') . ').');
                    }
                    $newLunas = (float) ($receivable->jumlah_lunas ?? 0) + (float) $request->deduction_amount;
                    $sisa     = (float) $receivable->jumlah - $newLunas;
                    $receivable->update([
                        'jumlah_lunas'  => $newLunas,
                        'status'        => $sisa <= 0 ? 'lunas' : 'cicilan',
                        'tanggal_lunas' => $sisa <= 0 ? now()->toDateString() : null,
                    ]);
                }
            }

            $honor->update($updateData);

            // Jurnal gagal → seluruh upload dibatalkan (tidak boleh ada honor dibayar tanpa jurnal)
            $jurnal = app(JournalService::class);
            if ($pertama && !\App\Models\JournalEntry::existsFor(HonorPayment::class, $honor->id)) {
                $jurnal->jurnalHonorDibayar($honor->fresh(['asesor']));
            }
            if ($receivable?->status === 'lunas'
                && !\App\Models\JournalEntry::existsFor(OtherReceivable::class . '_lunas', $receivable->id)) {
                $jurnal->jurnalPiutangLainnyaLunas($receivable->fresh(['coa']));
            }

            if ($pertama && $honor->asesor && method_exists($honor->asesor, 'notifications')) {
                $honor->asesor->notifications()->create([
                    'type'    => 'honor_dibayar',
                    'title'   => 'Honor Asesor Telah Ditransfer',
                    'message' => 'Honor asesmen Anda sejumlah Rp ' . number_format($honor->total, 0, ',', '.') .
                        ' telah ditransfer. Silakan konfirmasi penerimaan.',
                    'data'    => json_encode(['honor_payment_id' => $honor->id]),
                ]);
            }

            \DB::commit();
        } catch (\Exception $e) {
            \DB::rollBack();
            Storage::disk('private')->delete($path);
            return back()->with('error', 'Bukti transfer TIDAK disimpan. ' . $this->alasanGagal($e));
        }

        // File lama baru dihapus setelah semuanya tersimpan
        if ($fileLama && $fileLama !== $path) {
            Storage::disk('private')->delete($fileLama);
        }

        $msg = $pertama
            ? 'Bukti transfer berhasil diupload.'
            : ($honor->isDikonfirmasi() ? 'Bukti transfer berhasil diperbarui.' : 'Bukti transfer berhasil diganti.');

        return back()->with('success', $msg);
    }


    /**
     * Reset kwitansi — hanya boleh kalau belum ada bukti transfer.
     */
    public function resetKwitansi(HonorPayment $honor)
    {
        if (!$honor->can_reset) {
            return response()->json([
                'success' => false,
                'message' => 'Kwitansi tidak dapat direset karena sudah ada bukti transfer atau sudah dikonfirmasi.',
            ], 422);
        }

        DB::beginTransaction();
        try {
            $asesorId = $honor->asesor_id;

            // Jurnal beban/utang honor kwitansi ini ikut dihapus (dulu tertinggal → beban & utang dobel)
            app(JournalService::class)->hapusJurnal(HonorPayment::class . '_dibuat', $honor->id);

            $honor->details()->delete();
            $honor->delete();

            DB::commit();

            return response()->json([
                'success'  => true,
                'message'  => 'Kwitansi berhasil direset. Silakan atur ulang tarif honor.',
                'redirect' => route('bendahara.honor.show', $asesorId),
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::error('[HonorAsesor][resetKwitansi] ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => 'Gagal mereset kwitansi.'], 500);
        }
    }

    /**
     * Hapus kwitansi honor sepenuhnya (termasuk yang sudah ada bukti transfer),
     * untuk kasus salah bayar. Hanya boleh selama BELUM dikonfirmasi asesor.
     * Membalikkan cicilan hutang (jika ada), menghapus file bukti, dan menghapus
     * jurnal terkait (jurnal "dibuat" & "dibayar") sebelum menghapus kwitansi —
     * supaya Buku Besar, Laba Rugi, Neraca, Arus Kas ikut otomatis terkoreksi.
     */
    public function destroy(HonorPayment $honor)
    {
        // Honor historis (sebelum sistem) dicatat bendahara sendiri → boleh dihapus walau dikonfirmasi
        if ($honor->isDikonfirmasi() && !$honor->is_historis) {
            return response()->json([
                'success' => false,
                'message' => 'Kwitansi yang sudah dikonfirmasi asesor tidak dapat dihapus dari sini.',
            ], 422);
        }

        DB::beginTransaction();
        try {
            $asesorId = $honor->asesor_id;

            // Balikin cicilan hutang kalau kwitansi ini pernah dipakai untuk nyicil
            if ($honor->deduction_receivable_id && $honor->deduction_amount) {
                $receivable = OtherReceivable::lockForUpdate()->find($honor->deduction_receivable_id);
                if ($receivable) {
                    $newLunas = max(0, (float) ($receivable->jumlah_lunas ?? 0) - (float) $honor->deduction_amount);
                    $sisa     = (float) $receivable->jumlah - $newLunas;
                    $receivable->update([
                        'jumlah_lunas'  => $newLunas,
                        'status'        => $sisa <= 0 ? 'lunas' : ($newLunas > 0 ? 'cicilan' : 'outstanding'),
                        'tanggal_lunas' => $sisa <= 0 ? $receivable->tanggal_lunas : null,
                    ]);
                    // Tidak lunas lagi → jurnal pelunasannya ikut dibatalkan
                    if ($receivable->status !== 'lunas') {
                        app(JournalService::class)->hapusJurnal(OtherReceivable::class . '_lunas', $receivable->id);
                    }
                }
            }

            $fileBukti = $honor->bukti_transfer_path; // dihapus setelah commit

            // Hapus SEMUA jurnal terkait kwitansi ini — jurnal "dibuat" (beban honor)
            // dan jurnal "dibayar" (pelunasan bank), beserta baris-barisnya.
            $refTypes = [
                \App\Models\HonorPayment::class . '_dibuat', // jurnalHonorDibuat
                \App\Models\HonorPayment::class,              // jurnalHonorDibayar
            ];

            $entryIds = \App\Models\JournalEntry::where('ref_id', $honor->id)
                ->whereIn('ref_type', $refTypes)
                ->pluck('id');

            \App\Models\JournalEntryLine::whereIn('journal_entry_id', $entryIds)->delete();
            \App\Models\JournalEntry::whereIn('id', $entryIds)->delete();

            if ($honor->is_historis) {
                // Gagal mencatat audit → penghapusan dibatalkan
                \App\Services\AuditLogger::logWajib('honor.historis.hapus', $honor,
                    "Hapus honor sebelum sistem {$honor->nomor_kwitansi}", [
                        'asesor_id' => $honor->asesor_id,
                        'total'     => (float) $honor->total,
                        'rincian'   => $honor->details()->get()->toArray(),
                    ]);
            }

            $honor->details()->delete();
            $honor->delete();

            DB::commit();

            if ($fileBukti) {
                Storage::disk('private')->delete($fileBukti);
            }

            return response()->json([
                'success'  => true,
                'message'  => 'Kwitansi honor & jurnal terkait berhasil dihapus.',
                'redirect' => route('bendahara.honor.show', $asesorId),
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Gagal menghapus kwitansi: ' . $this->alasanGagal($e),
            ], 500);
        }
    }

    /**
     * Download bukti transfer.
     */
    public function downloadBukti(HonorPayment $honor, Request $request): \Symfony\Component\HttpFoundation\Response
    {
        abort_unless($honor->bukti_transfer_path, 404, 'Bukti transfer belum diupload.');

        $path = storage_path('app/private/' . $honor->bukti_transfer_path);
        abort_unless(file_exists($path), 404, 'File tidak ditemukan.');

        $ext      = strtolower(pathinfo($honor->bukti_transfer_path, PATHINFO_EXTENSION));
        $isImage  = in_array($ext, ['jpg', 'jpeg', 'png']);
        $filename = $honor->bukti_transfer_name ?? 'bukti-honor.' . $ext;

        if ($request->boolean('download')) {
            return response()->download($path, $filename);
        }

        return response()->file($path, [
            'Content-Type' => $isImage
                ? 'image/' . ($ext === 'jpg' ? 'jpeg' : $ext)
                : 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . $filename . '"',
        ]);
    }

    /**
     * Generate PDF kwitansi honor.
     * Asesor hanya bisa akses kalau sudah dibayar/dikonfirmasi.
     */
    public function pdfKwitansi(HonorPayment $honor)
    {
        // Guard untuk asesor
        if (auth()->user()->role === 'asesor') {
            $asesor = auth()->user()->asesor;
            abort_if(!$asesor || $asesor->id !== $honor->asesor_id, 403);
            abort_if(!$honor->asesor_can_view, 403, 'Kwitansi belum tersedia.');
        }

        $honor->load([
            'asesor.user',
            'details.schedule.skema',
            'details.schedule.tuk',
            'details.schedule.asesmens',
            'deductionReceivable',
        ]);

        $isDraft = !$honor->isDikonfirmasi();

        $ttdAsesor = null;
        if (!$isDraft) {
            $ttdAsesor = $honor->asesor->user?->signature_image ?? null;
        }

        // Generate kwitansi PDF via DomPDF
        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('pdf.honor-kwitansi', [
            'honor'     => $honor,
            'isDraft'   => $isDraft,
            'ttdAsesor' => $ttdAsesor,
        ])->setPaper('A4', 'landscape');

        $filename = 'Kwitansi_Honor_' . str_replace('/', '-', $honor->nomor_kwitansi) . '.pdf';
        if ($isDraft) {
            $filename = 'DRAFT_' . $filename;
        }

        // Cek apakah bisa merge
        $buktiPath = $honor->bukti_transfer_path
            ? storage_path('app/private/' . $honor->bukti_transfer_path)
            : null;

        // Cek FPDI tersedia — pakai try/catch, bukan ::class (throw error kalau belum install)
        $fpdiAda = false;
        try {
            $fpdiAda = class_exists('setasign\Fpdi\Fpdi');
        } catch (\Throwable $e) {
            $fpdiAda = false;
        }

        $shouldMerge = !$isDraft
            && $buktiPath
            && file_exists($buktiPath)
            && $fpdiAda;

        if ($shouldMerge) {
            try {
                $kwitansiString = $pdf->output();
                $mergedPdf      = app(\App\Services\PdfMergeService::class)
                    ->mergeKwitansiDenganBukti($kwitansiString, $buktiPath);

                if (request()->boolean('preview')) {
                    return response($mergedPdf, 200, [
                        'Content-Type'        => 'application/pdf',
                        'Content-Disposition' => 'inline; filename="' . $filename . '"',
                    ]);
                }

                return response($mergedPdf, 200, [
                    'Content-Type'        => 'application/pdf',
                    'Content-Disposition' => 'attachment; filename="' . $filename . '"',
                    'Content-Length'      => strlen($mergedPdf),
                ]);
            } catch (\Throwable $e) {
                \Log::warning('[PdfMerge] Gagal merge, fallback ke kwitansi saja: ' . $e->getMessage());
                // Fallback: return kwitansi tanpa bukti
            }
        }

        return request()->boolean('preview')
            ? $pdf->stream($filename)
            : $pdf->download($filename);
    }

    public function updateNomor(Request $request, HonorPayment $honor)
    {
        $request->validate([
            'nomor_kwitansi' => [
                'required',
                'string',
                'max:100',
                \Illuminate\Validation\Rule::unique('honor_payments', 'nomor_kwitansi')->ignore($honor->id),
            ],
        ], [
            'nomor_kwitansi.required' => 'Nomor kwitansi wajib diisi.',
            'nomor_kwitansi.unique'   => 'Nomor sudah digunakan kwitansi lain.',
        ]);

        $honor->update(['nomor_kwitansi' => $request->nomor_kwitansi]);

        return response()->json([
            'success' => true,
            'nomor'   => $honor->nomor_kwitansi,
            'message' => 'Nomor kwitansi berhasil diperbarui.',
        ]);
    }
}
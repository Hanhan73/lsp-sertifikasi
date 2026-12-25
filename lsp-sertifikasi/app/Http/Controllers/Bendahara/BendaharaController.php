<?php

namespace App\Http\Controllers\Bendahara;

use App\Http\Controllers\Concerns\PesanGagal;
use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\Asesmen;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use App\Models\Invoice;
use App\Models\CollectivePayment;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Barryvdh\DomPDF\Facade\Pdf;
use App\Services\JournalService;


class BendaharaController extends Controller
{
    use PesanGagal;

    /**
     * Dashboard bendahara — statistik ringkas.
     */
    public function dashboard()
    {
        $stats = [
            'pending'  => Payment::where('status', 'pending')->whereNotNull('proof_path')->count(),
            'verified' => Payment::where('status', 'verified')->whereMonth('verified_at', now()->month)->count(),
            'rejected' => Payment::where('status', 'rejected')->whereMonth('updated_at', now()->month)->count(),
            'total_bulan' => Payment::where('status', 'verified')
                ->whereMonth('verified_at', now()->month)
                ->sum('amount'),
        ];

        $pending = Payment::with(['asesmen.skema', 'asesmen.tuk'])
            ->where('status', 'pending')
            ->whereNotNull('proof_path')
            ->latest()
            ->take(5)
            ->get();

        // Peringatan: transaksi tanpa jurnal (laporan keuangan jadi tidak lengkap)
        $jurnalHilang = app(\App\Services\CekJurnalService::class)->ringkasan();

        return view('bendahara.dashboard', compact('stats', 'pending', 'jurnalHilang'));
    }

    /**
     * Daftar semua pembayaran mandiri.
     */
    public function index(Request $request)
    {
        $query = Payment::with(['asesmen.skema', 'asesmen.tuk', 'asesmen.user', 'verifier'])
            ->whereHas('asesmen', fn($q) => $q->where('is_collective', false));

        if ($request->status) {
            $query->where('status', $request->status);
        }

        if ($request->search) {
            $query->whereHas('asesmen', function ($q) use ($request) {
                $q->where('full_name', 'like', '%' . $request->search . '%')
                    ->orWhere('nik', 'like', '%' . $request->search . '%');
            });
        }

        // Prioritaskan yang ada bukti tapi belum diverifikasi
        $payments = $query->orderByRaw("
            CASE status
                WHEN 'pending' THEN 0
                WHEN 'rejected' THEN 1
                WHEN 'verified' THEN 2
            END
        ")->orderBy('created_at', 'desc')->paginate(20);

        return view('bendahara.payments.index', compact('payments'));
    }

    /**
     * Detail + form verifikasi satu pembayaran.
     */
    public function show(Payment $payment)
    {
        $payment->load(['asesmen.skema', 'asesmen.tuk', 'asesmen.user', 'verifier']);
        return view('bendahara.payments.show', compact('payment'));
    }

    /**
     * Verifikasi (setujui) pembayaran.
     */
    public function verify(Request $request, Payment $payment)
    {
        abort_if($payment->status === 'verified', 422, 'Pembayaran sudah terverifikasi.');

        $request->validate([
            'notes' => 'nullable|string|max:500',
        ]);

        try {
            DB::transaction(function () use ($payment, $request) {
                $payment->update([
                    'status'      => 'verified',
                    'verified_by' => auth()->id(),
                    'verified_at' => now(),
                    'notes'       => $request->notes ?? 'Diverifikasi oleh bendahara.',
                ]);

                // Jurnal piutang (kalau belum ada) + pelunasan. Gagal → verifikasi dibatalkan.
                app(JournalService::class)->jurnalPembayaranTerverifikasi($payment->fresh());

                // Tandai pembayaran sudah OK supaya flow asesi tidak terblokir.
                $asesmen = $payment->asesmen;
                if ($asesmen->status === 'payment_pending') {
                    $asesmen->update(['status' => 'data_completed']);
                }
            });
        } catch (\Exception $e) {
            return back()->with('error', 'Pembayaran TIDAK diverifikasi. ' . $this->alasanGagal($e));
        }

        Log::info('[PAYMENT-VERIFY] Bendahara verifikasi pembayaran', [
            'payment_id' => $payment->id,
            'asesmen_id' => $payment->asesmen_id,
            'by'         => auth()->id(),
        ]);

        return redirect()->route('bendahara.payments.index')
            ->with('success', "Pembayaran #{$payment->id} atas nama {$payment->asesmen->full_name} berhasil diverifikasi.");
    }

    /**
     * Tolak pembayaran dengan alasan.
     */
    public function reject(Request $request, Payment $payment)
    {
        abort_if($payment->status === 'verified', 422, 'Pembayaran sudah terverifikasi, tidak bisa ditolak.');
        abort_if(\App\Models\JournalEntry::existsFor(Payment::class, $payment->id), 422,
            'Pembayaran ini sudah tercatat lunas di jurnal keuangan, tidak bisa ditolak.');

        $request->validate([
            'rejection_notes' => 'required|string|max:500',
        ]);

        $payment->update([
            'status'          => 'rejected',
            'rejection_notes' => $request->rejection_notes,
            'verified_by'     => auth()->id(),
            'verified_at'     => now(),
        ]);

        // Kembalikan status asesmen supaya asesi bisa upload ulang
        $asesmen = $payment->asesmen;
        if (in_array($asesmen->status, ['payment_pending', 'data_completed'])) {
            $asesmen->update(['status' => 'data_completed']);
        }

        Log::info('[PAYMENT-REJECT] Bendahara tolak pembayaran', [
            'payment_id' => $payment->id,
            'asesmen_id' => $payment->asesmen_id,
            'reason'     => $request->rejection_notes,
        ]);

        return redirect()->route('bendahara.payments.index')
            ->with('warning', "Pembayaran #{$payment->id} ditolak. Asesi diminta upload ulang.");
    }

    /**
     * Download bukti pembayaran.
     */
    public function downloadBukti(Payment $payment)
    {
        abort_if(!$payment->proof_path, 404, 'Bukti tidak ditemukan.');
        abort_if(!Storage::disk('private')->exists($payment->proof_path), 404, 'File tidak ada di storage.');

        $ext      = pathinfo($payment->proof_path, PATHINFO_EXTENSION);
        $filename = 'bukti-' . $payment->asesmen->full_name . '-' . $payment->id . '.' . $ext;

        return Storage::disk('private')->download($payment->proof_path, $filename);
    }

    /**
     * Halaman daftar skema + tarif honor asesor per asesi.
     */
    public function tarifHonorIndex()
    {
        $skemas = \App\Models\Skema::where('is_active', true)
            ->orderBy('code')
            ->get(['id', 'code', 'name', 'jenis_skema', 'honor_per_asesi']);

        return view('bendahara.tarif-honor.index', compact('skemas'));
    }

    /**
     * AJAX PATCH — update honor_per_asesi satu skema.
     * Hanya bendahara yang bisa akses (sudah dijaga oleh middleware role:bendahara).
     */
    public function tarifHonorUpdate(Request $request, \App\Models\Skema $skema)
    {
        $request->validate([
            'honor_per_asesi' => 'required|integer|min:0',
        ]);

        $skema->update(['honor_per_asesi' => (int) $request->honor_per_asesi]);

        return response()->json([
            'success'        => true,
            'honor_per_asesi' => $skema->honor_per_asesi,
            'message'        => 'Tarif honor berhasil disimpan.',
        ]);
    }

    // ── Invoice Kolektif ──────────────────────────────────────────────────────

    public function kolektifInvoiceShow($batchId)
    {
        abort_if(Asesmen::isBatchDummy($batchId), 404, 'Batch simulasi tidak ditagihkan.');

        $asesmens = Asesmen::where('collective_batch_id', $batchId)
            ->with(['skema', 'tuk'])
            ->get();
        abort_if($asesmens->isEmpty(), 404);

        $tuk     = $asesmens->first()->tuk;
        $invoice = Invoice::where('batch_id', $batchId)->first();

        $skemaGroups = $asesmens->groupBy('skema_id')->map(function ($group) {
            $skema = $group->first()->skema;
            return [
                'skema_id'     => $skema->id,
                'skema_name'   => $skema->name,
                'jumlah'       => $group->count(),
                'harga_satuan' => $skema->fee ?? 0,
                'subtotal'     => 0,
            ];
        })->values();

        if ($invoice) {
            $skemaGroups        = collect($invoice->items);
            $collectivePayments = $invoice->collectivePayments;
        } else {
            $collectivePayments = collect();
        }

        return view('bendahara.payments.kolektif-invoice', compact(
            'asesmens',
            'tuk',
            'batchId',
            'invoice',
            'skemaGroups',
            'collectivePayments'
        ));
    }

    /**
     * Level 1 — Daftar TUK yang punya batch kolektif
     */
    public function kolektif()
    {
        // Batch simulasi (akun dummy) tidak pernah ditagihkan.
        $tuks = Asesmen::bukanDummy()->where('is_collective', true)
            ->whereNotNull('collective_batch_id') // peserta "tanpa batch" tidak ditagihkan
            ->select(
                'tuk_id',
                DB::raw('COUNT(DISTINCT collective_batch_id) as jumlah_batch'),
                DB::raw('COUNT(*) as jumlah_asesi')
            )
            ->groupBy('tuk_id')
            ->with('tuk')
            ->get()
            ->map(function ($row) {
                // Invoice yang mencakup batch dari TUK ini
                $batchIds = Asesmen::where('tuk_id', $row->tuk_id)
                    ->where('is_collective', true)
                    ->pluck('collective_batch_id')
                    ->unique()
                    ->values()
                    ->toArray();

                $row->pending_invoice = Invoice::where('tuk_id', $row->tuk_id)
                    ->where('status', 'draft')
                    ->count();

                $row->pending_angsuran = CollectivePayment::whereHas(
                    'invoice',
                    fn($q) =>
                    $q->where('tuk_id', $row->tuk_id)
                )->where('status', 'pending')->whereNotNull('proof_path')->count();

                return $row;
            });

        return view('bendahara.payments.kolektif', compact('tuks'));
    }

    /**
     * Level 2 — Daftar batch + daftar invoice milik TUK ini
     * Batch yang belum masuk invoice manapun bisa dipilih untuk invoice baru
     */
    public function kolektifTuk(\App\Models\Tuk $tuk)
    {
        // Semua batch milik TUK ini
        $batches = Asesmen::bukanDummy()->where('is_collective', true)
            ->whereNotNull('collective_batch_id') // peserta "tanpa batch" tidak ditagihkan
            ->where('tuk_id', $tuk->id)
            ->select(
                'collective_batch_id',
                'tuk_id',
                DB::raw('COUNT(*) as jumlah_asesi'),
                DB::raw('MIN(registration_date) as tanggal_daftar')
            )
            ->groupBy('collective_batch_id', 'tuk_id')
            ->orderByDesc('tanggal_daftar')
            ->get()
            ->map(function ($b) {
                $b->skema_names = Asesmen::where('collective_batch_id', $b->collective_batch_id)
                    ->with('skema')->get()->pluck('skema.name')->unique()->filter()->values();

                // Cari invoice yang mengandung batch ini
                $b->invoice = Invoice::where('tuk_id', $b->tuk_id)
                    ->whereJsonContains('batch_ids', $b->collective_batch_id)
                    ->with('collectivePayments')
                    ->first();

                return $b;
            });

        // Daftar invoice yang sudah ada untuk TUK ini
        $invoices = Invoice::where('tuk_id', $tuk->id)
            ->with('collectivePayments')
            ->orderByDesc('issued_at')
            ->get()
            ->map(function ($inv) {
                $inv->batch_count  = count($inv->batch_ids);
                $inv->total_asesi  = Asesmen::whereIn('collective_batch_id', $inv->batch_ids)->count();
                $inv->skema_names  = Asesmen::whereIn('collective_batch_id', $inv->batch_ids)
                    ->with('skema')->get()->pluck('skema.name')->unique()->filter()->values();
                return $inv;
            });

        return view('bendahara.payments.kolektif-tuk', compact('tuk', 'batches', 'invoices'));
    }

    /**
     * Level 3 — Detail invoice (multi-batch)
     */
    public function kolektifDetail(Invoice $invoice)
    {
        $invoice->load('collectivePayments', 'tuk');
        $tuk = $invoice->tuk;

        // Semua asesi dari semua batch dalam invoice ini
        $asesmens = Asesmen::whereIn('collective_batch_id', $invoice->batch_ids)
            ->with(['skema', 'tuk'])
            ->get();

        $collectivePayments = $invoice->collectivePayments;

        // skemaGroups untuk form edit (hanya saat draft)
        $skemaGroups = collect($invoice->items);

        // Jumlah di item invoice adalah snapshot saat dibuat; bandingkan dengan peserta batch sekarang.
        $selisihPeserta = $this->selisihPeserta($invoice);
        $kandidatGabung = $invoice->status === 'draft' ? $this->kandidatGabung($invoice) : collect();

        return view('bendahara.payments.kolektif-detail', compact(
            'invoice',
            'tuk',
            'asesmens',
            'skemaGroups',
            'collectivePayments',
            'selisihPeserta',
            'kandidatGabung'
        ));
    }

    /**
     * Item invoice dihitung ulang dari peserta batch saat ini.
     * Harga satuan item lama dipertahankan; skema baru memakai tarif skema.
     */
    private function itemSesuaiPeserta(Invoice $invoice, ?array $batchIds = null, array $itemTambahan = []): array
    {
        // Harga satuan: item invoice ini didahulukan, lalu item invoice yang digabung.
        $lama = collect($itemTambahan)->keyBy('skema_id')->replace(collect($invoice->items)->keyBy('skema_id'));

        return Asesmen::bukanDummy()->whereIn('collective_batch_id', $batchIds ?? $invoice->batch_ids ?? [])
            ->with('skema')->get()
            ->groupBy('skema_id')
            ->map(function ($group, $skemaId) use ($lama) {
                $skema  = $group->first()->skema;
                $harga  = (float) ($lama[$skemaId]['harga_satuan'] ?? $skema?->fee ?? 0);
                $jumlah = $group->count();
                return [
                    'skema_id'     => (int) $skemaId,
                    'skema_name'   => $lama[$skemaId]['skema_name'] ?? $skema?->name ?? '-',
                    'jumlah'       => $jumlah,
                    'harga_satuan' => $harga,
                    'subtotal'     => $harga * $jumlah,
                ];
            })->values()->all();
    }

    /** @return array<int, array{skema_name: string, di_invoice: int, sekarang: int}> */
    private function selisihPeserta(Invoice $invoice): array
    {
        $lama = collect($invoice->items)->keyBy('skema_id');
        $baru = collect($this->itemSesuaiPeserta($invoice))->keyBy('skema_id');

        return $lama->keys()->merge($baru->keys())->unique()
            ->map(fn ($id) => [
                'skema_name' => $baru[$id]['skema_name'] ?? $lama[$id]['skema_name'] ?? '-',
                'di_invoice' => (int) ($lama[$id]['jumlah'] ?? 0),
                'sekarang'   => (int) ($baru[$id]['jumlah'] ?? 0),
            ])
            ->filter(fn ($r) => $r['di_invoice'] !== $r['sekarang'])
            ->values()->all();
    }

    /** Invoice draft lain milik TUK yang sama, kandidat untuk digabung ke invoice ini. */
    private function kandidatGabung(Invoice $invoice)
    {
        return Invoice::where('tuk_id', $invoice->tuk_id)
            ->where('status', 'draft')
            ->where('id', '!=', $invoice->id)
            ->withCount('collectivePayments')
            ->orderBy('sequence_number')
            ->get();
    }

    /**
     * Gabungkan invoice draft lain (TUK sama) ke invoice ini: batch-nya dipindah ke sini,
     * item dihitung ulang dari peserta, lalu invoice yang digabung dihapus.
     */
    public function kolektifInvoiceGabung(Request $request, Invoice $invoice)
    {
        $request->validate(['gabung_id' => 'required|integer']);

        try {
            $hasil = DB::transaction(function () use ($request, $invoice) {
                $utama = Invoice::lockForUpdate()->findOrFail($invoice->id);
                $lain  = Invoice::lockForUpdate()->findOrFail($request->gabung_id);

                $tolak = match (true) {
                    $utama->id === $lain->id                 => 'Tidak bisa menggabungkan invoice dengan dirinya sendiri.',
                    $utama->status !== 'draft' || $lain->status !== 'draft' => 'Kedua invoice harus berstatus draft. Tarik invoice yang terkirim ke draft dulu.',
                    (int) $utama->tuk_id !== (int) $lain->tuk_id => 'Invoice yang digabung harus milik TUK yang sama.',
                    $utama->collectivePayments()->exists() || $lain->collectivePayments()->exists()
                        => 'Salah satu invoice sudah punya angsuran. Hapus angsurannya dulu sebelum digabung.',
                    \App\Models\JournalEntry::existsFor(Invoice::class . '_piutang', $utama->id)
                        || \App\Models\JournalEntry::existsFor(Invoice::class . '_piutang', $lain->id)
                        => 'Salah satu invoice sudah tercatat di jurnal piutang.',
                    default => null,
                };
                if ($tolak) {
                    throw new \RuntimeException($tolak);
                }

                $batchIds = array_values(array_unique(array_merge($utama->batch_ids ?? [], $lain->batch_ids ?? [])));
                $items    = $this->itemSesuaiPeserta($utama, $batchIds, $lain->items ?? []);
                if (empty($items)) {
                    throw new \RuntimeException('Batch di kedua invoice tidak punya peserta.');
                }

                $sebelum = [
                    'utama' => $utama->only(['invoice_number', 'batch_ids', 'items', 'total_amount']),
                    'lain'  => $lain->only(['id', 'invoice_number', 'batch_ids', 'items', 'total_amount', 'notes']),
                ];

                $utama->update([
                    'batch_ids'    => $batchIds,
                    'items'        => $items,
                    'total_amount' => collect($items)->sum('subtotal'),
                ]);
                $lain->delete();

                \App\Services\AuditLogger::log('invoice.gabung', $utama,
                    "Gabung invoice {$sebelum['lain']['invoice_number']} ke {$utama->invoice_number}",
                    ['sebelum' => $sebelum, 'sesudah' => ['batch_ids' => $batchIds, 'items' => $items, 'total_amount' => (float) $utama->total_amount]]);

                return [$utama, $sebelum['lain']['invoice_number']];
            });
        } catch (\Exception $e) {
            return back()->with('error', 'Invoice TIDAK digabung. ' . $this->alasanGagal($e));
        }

        [$utama, $nomorLain] = $hasil;

        return redirect()->route('bendahara.payments.kolektif.detail', $utama)
            ->with('success', "Invoice {$nomorLain} digabung ke invoice ini. Total baru Rp "
                . number_format($utama->total_amount, 0, ',', '.') . '. Periksa harga satuan sebelum dikirim.');
    }

    /** Sesuaikan jumlah asesi di invoice draft dengan peserta batch saat ini. */
    public function kolektifInvoiceSinkronPeserta(Invoice $invoice)
    {
        abort_if($invoice->status !== 'draft', 403, 'Tarik invoice ke draft dulu sebelum menyesuaikan jumlah peserta.');

        $items = $this->itemSesuaiPeserta($invoice);
        if (empty($items)) {
            return back()->with('error', 'Batch di invoice ini tidak punya peserta lagi. Hapus atau ubah invoice secara manual.');
        }

        $sebelum = ['items' => $invoice->items, 'total_amount' => (float) $invoice->total_amount];
        $invoice->update(['items' => $items, 'total_amount' => collect($items)->sum('subtotal')]);

        \App\Services\AuditLogger::log('invoice.sinkron_peserta', $invoice, 'Sesuaikan jumlah peserta invoice ' . $invoice->invoice_number,
            ['sebelum' => $sebelum, 'sesudah' => ['items' => $items, 'total_amount' => (float) $invoice->total_amount]]);

        return redirect()->route('bendahara.payments.kolektif.detail', $invoice)
            ->with('success', 'Jumlah peserta invoice disesuaikan. Total baru Rp ' . number_format($invoice->total_amount, 0, ',', '.') . '.');
    }

    /**
     * Bulk store — buat 1 invoice dari beberapa batch terpilih
     */
    public function kolektifInvoiceStoreBulk(Request $request, \App\Models\Tuk $tuk)
    {
        $request->validate([
            'batch_ids'   => 'required|array|min:1',
            'batch_ids.*' => 'required|string',
        ]);

        $batchIds = $request->batch_ids;

        // Validasi: semua batch harus milik TUK ini
        $validBatches = Asesmen::bukanDummy()->where('tuk_id', $tuk->id)
            ->where('is_collective', true)
            ->whereIn('collective_batch_id', $batchIds)
            ->pluck('collective_batch_id')
            ->unique()
            ->values()
            ->toArray();

        if (empty($validBatches)) {
            return back()->with('error', 'Tidak ada batch valid yang dipilih.');
        }

        // Cek batch yang sudah masuk invoice lain
        $alreadyInvoiced = [];
        foreach ($validBatches as $batchId) {
            if (Invoice::where('tuk_id', $tuk->id)
                ->whereJsonContains('batch_ids', $batchId)
                ->exists()
            ) {
                $alreadyInvoiced[] = $batchId;
            }
        }

        $toProcess = array_diff($validBatches, $alreadyInvoiced);

        if (empty($toProcess)) {
            return back()->with('error', 'Semua batch yang dipilih sudah memiliki invoice.');
        }

        // Build items — group by skema dari semua batch terpilih
        $asesmens = Asesmen::whereIn('collective_batch_id', $toProcess)
            ->where('tuk_id', $tuk->id)
            ->with('skema')
            ->get();

        $items = $asesmens->groupBy('skema_id')->map(function ($group) {
            $skema  = $group->first()->skema;
            $jumlah = $group->count();
            $harga  = (float) ($skema->fee ?? 0);
            return [
                'skema_id'     => $skema->id,
                'skema_name'   => $skema->name,
                'jumlah'       => $jumlah,
                'harga_satuan' => $harga,
                'subtotal'     => $harga * $jumlah,
            ];
        })->values()->toArray();

        $total = collect($items)->sum('subtotal');

        $invoice = DB::transaction(function () use ($tuk, $toProcess, $items, $total) {
            $n = Invoice::generateNumber();
            return Invoice::create([
                'invoice_number'    => $n['invoice_number'],
                'sequence_number'   => $n['sequence_number'],
                'invoice_year'      => $n['invoice_year'],
                'batch_ids'         => array_values($toProcess),
                'tuk_id'            => $tuk->id,
                'issued_by'         => Auth::id(),
                'issued_at'         => now(),
                'recipient_name'    => $tuk->name,
                'recipient_address' => $tuk->address ?? '',
                'items'             => $items,
                'total_amount'      => $total,
                'notes'             => null,
                'status'            => 'draft',
            ]);
        });

        $msg = 'Invoice ' . $invoice->invoice_number . ' berhasil dibuat untuk '
            . count($toProcess) . ' batch.';

        if (!empty($alreadyInvoiced)) {
            $msg .= ' ' . count($alreadyInvoiced) . ' batch dilewati (sudah ada invoice).';
        }

        return redirect()->route('bendahara.payments.kolektif.detail', $invoice)
            ->with('success', $msg);
    }

    /**
     * Store invoice manual (single atau multi-batch via form detail)
     */
    public function kolektifInvoiceStore(Request $request)
    {
        $request->validate([
            'batch_ids'              => 'required|array|min:1',
            'batch_ids.*'            => 'required|string',
            'tuk_id'                 => 'required|integer|exists:tuks,id',
            'recipient_name'         => 'required|string|max:255',
            'recipient_address'      => 'nullable|string',
            'items'                  => 'required|array|min:1',
            'items.*.skema_id'       => 'required|integer',
            'items.*.skema_name'     => 'required|string',
            'items.*.jumlah'         => 'required|integer|min:1',
            'items.*.harga_satuan'   => 'required|numeric|min:0',
            'notes'                  => 'nullable|string',
        ]);

        abort_if(
            collect($request->batch_ids)->contains(fn($id) => Asesmen::isBatchDummy($id)),
            422,
            'Batch simulasi tidak bisa ditagihkan.'
        );

        $tuk = \App\Models\Tuk::findOrFail($request->tuk_id);

        $items = collect($request->items)->map(function ($item) {
            $item['subtotal'] = (float) $item['harga_satuan'] * (int) $item['jumlah'];
            return $item;
        })->toArray();

        $invoice = DB::transaction(function () use ($request, $items, $tuk) {
            $n = Invoice::generateNumber();
            return Invoice::create([
                'invoice_number'    => $n['invoice_number'],
                'sequence_number'   => $n['sequence_number'],
                'invoice_year'      => $n['invoice_year'],
                'batch_ids'         => $request->batch_ids,
                'tuk_id'            => $tuk->id,
                'issued_by'         => Auth::id(),
                'issued_at'         => now(),
                'recipient_name'    => $request->recipient_name,
                'recipient_address' => $request->recipient_address,
                'items'             => $items,
                'total_amount'      => collect($items)->sum('subtotal'),
                'notes'             => $request->notes,
                'status'            => 'draft',
            ]);
        });

        return redirect()->route('bendahara.payments.kolektif.detail', $invoice)
            ->with('success', 'Invoice ' . $invoice->invoice_number . ' berhasil dibuat.');
    }

    public function kolektifInvoiceUpdate(Request $request, Invoice $invoice)
    {
        abort_if($invoice->status !== 'draft', 403, 'Invoice sudah dikirim, tidak bisa diubah.');

        $request->validate([
            'recipient_name'         => 'required|string|max:255',
            'recipient_address'      => 'nullable|string',
            'items'                  => 'required|array|min:1',
            'items.*.skema_id'       => 'required|integer',
            'items.*.skema_name'     => 'required|string',
            'items.*.jumlah'         => 'required|integer|min:1',
            'items.*.harga_satuan'   => 'required|numeric|min:0',
            'notes'                  => 'nullable|string',
            'notes_kwitansi'         => 'nullable|string|max:500', // ← tambah
        ]);

        $items = collect($request->items)->map(function ($item) {
            $item['subtotal'] = (float) $item['harga_satuan'] * (int) $item['jumlah'];
            return $item;
        })->toArray();

        $invoice->update([
            'recipient_name'    => $request->recipient_name,
            'recipient_address' => $request->recipient_address,
            'items'             => $items,
            'total_amount'      => collect($items)->sum('subtotal'),
            'notes'             => $request->notes,
            'notes_kwitansi'    => $request->notes_kwitansi, // ← tambah
        ]);

        return redirect()->route('bendahara.payments.kolektif.detail', $invoice)
            ->with('success', 'Invoice berhasil diperbarui.');
    }
    
    public function kolektifInvoiceSend(Invoice $invoice)
    {
        abort_if($invoice->status !== 'draft', 403);

        // Status & jurnal piutang kolektif disimpan bersama. Jurnal gagal → invoice tetap draft.
        try {
            DB::transaction(function () use ($invoice) {
                $invoice->update(['status' => 'sent']);
                if (!\App\Models\JournalEntry::existsFor(Invoice::class . '_piutang', $invoice->id)) {
                    app(JournalService::class)->jurnalPiutangInvoice($invoice);
                }
            });
        } catch (\Exception $e) {
            return back()->with('error', 'Invoice TIDAK dikirim. ' . $this->alasanGagal($e));
        }

        return redirect()->route('bendahara.payments.kolektif.detail', $invoice)
            ->with('success', 'Invoice telah dikirim ke TUK.');
    }

    /**
 * Tarik kembali invoice yang sudah terkirim ke status draft.
 * Hanya boleh selama BELUM ada angsuran yang diproses (upload bukti/verified) —
 * kalau sudah ada pembayaran berjalan, terlalu berisiko untuk ditarik kembali.
 */
public function kolektifInvoiceUnsend(Invoice $invoice)
{
    abort_if($invoice->status !== 'sent', 403, 'Invoice ini tidak dalam status terkirim.');

    $adaPembayaranBerjalan = $invoice->collectivePayments()
        ->where(function ($q) {
            $q->whereNotNull('proof_path')->orWhere('status', 'verified');
        })->exists();

    abort_if($adaPembayaranBerjalan, 403, 'Invoice tidak bisa ditarik kembali karena sudah ada angsuran yang diproses.');

    DB::beginTransaction();
    try {
        // Hapus jurnal piutang yang dibuat saat invoice dikirim
        $entryIds = \App\Models\JournalEntry::where('ref_type', Invoice::class . '_piutang')
            ->where('ref_id', $invoice->id)
            ->pluck('id');

        \App\Models\JournalEntryLine::whereIn('journal_entry_id', $entryIds)->delete();
        \App\Models\JournalEntry::whereIn('id', $entryIds)->delete();

        // Hapus draft angsuran kosong (belum ada bukti bayar sama sekali)
        $invoice->collectivePayments()->whereNull('proof_path')->delete();

        $invoice->update(['status' => 'draft']);

        DB::commit();

        return redirect()->route('bendahara.payments.kolektif.detail', $invoice)
            ->with('success', 'Invoice berhasil ditarik kembali ke draft. Silakan periksa/edit lalu kirim ulang.');
    } catch (\Exception $e) {
        DB::rollBack();
        \Log::error('[INVOICE-UNSEND] ' . $e->getMessage());
        return back()->with('error', 'Gagal menarik kembali invoice: ' . $e->getMessage());
    }
}

    /**
     * Batalkan invoice yang masih draft: invoice dihapus, batch-nya kembali "belum dibuat invoice".
     * Ikut dihapus: angsuran yang belum ada bukti bayar, dan jurnal yang terkait invoice ini (bila ada).
     * Ditolak bila sudah ada angsuran dengan bukti bayar atau terverifikasi (uang sudah masuk).
     */
    public function kolektifInvoiceHapus(Invoice $invoice)
    {
        try {
            [$nomor, $batchIds, $tukId, $jumlahAngsuran] = DB::transaction(function () use ($invoice) {
                $inv = Invoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();

                if ($inv->status !== 'draft') {
                    throw new \RuntimeException('Hanya invoice berstatus draft yang bisa dibatalkan. Tarik ke draft dulu bila sudah dikirim.');
                }
                $angsuran = $inv->collectivePayments()->lockForUpdate()->get();
                if ($angsuran->contains(fn ($cp) => $cp->proof_path || $cp->status === 'verified')) {
                    throw new \RuntimeException('Sudah ada angsuran dengan bukti bayar atau terverifikasi. Selesaikan atau hapus angsuran itu dulu.');
                }

                // Jurnal yang menunjuk invoice atau angsurannya (seharusnya belum ada saat draft).
                $entryIds = \App\Models\JournalEntry::where(fn ($q) => $q
                        ->where(fn ($x) => $x->whereIn('ref_type', [Invoice::class, Invoice::class . '_piutang'])->where('ref_id', $inv->id))
                        ->orWhere(fn ($x) => $x->where('ref_type', CollectivePayment::class)->whereIn('ref_id', $angsuran->pluck('id'))))
                    ->pluck('id');
                \App\Models\JournalEntryLine::whereIn('journal_entry_id', $entryIds)->delete();
                \App\Models\JournalEntry::whereIn('id', $entryIds)->delete();

                $inv->collectivePayments()->delete();
                $data = [$inv->invoice_number, $inv->batch_ids ?? [], $inv->tuk_id, $angsuran->count()];
                $salinan = $inv->only(['recipient_name', 'items', 'total_amount', 'issued_by', 'issued_at', 'notes']);
                $inv->delete();

                // Di dalam transaksi: kalau audit gagal dicatat, pembatalan ikut dibatalkan.
                \App\Services\AuditLogger::logWajib('invoice.batal_draft', null, "Invoice draft {$data[0]} dibatalkan (dihapus)", [
                    'invoice_id' => $invoice->id, 'nomor' => $data[0], 'batch_ids' => $data[1], 'tuk_id' => $data[2],
                    'angsuran_dihapus' => $data[3], 'angsuran' => $angsuran->map->only(['installment_number', 'amount', 'due_date', 'status'])->all(),
                    'jurnal_dihapus' => $entryIds->all(), 'invoice' => $salinan,
                ]);

                return $data;
            });
        } catch (\Throwable $e) {
            return back()->with('error', 'Invoice TIDAK dibatalkan. ' . $this->alasanGagal($e));
        }

        return redirect()->route('bendahara.payments.kolektif.tuk', $tukId)
            ->with('success', "Invoice {$nomor} dibatalkan. Batch " . implode(', ', $batchIds) . ' kembali belum dibuat invoice.');
    }

    public function kolektifInvoicePdf(Invoice $invoice)
    {
        $pdf      = Pdf::loadView('pdf.invoice-kolektif', compact('invoice'))->setPaper('A4');
        $filename = 'Invoice_' . str_replace('/', '-', $invoice->invoice_number) . '.pdf';
        return $pdf->download($filename);
    }

    public function kolektifKwitansi(Invoice $invoice, Request $request)
    {
        $versi = $request->query('versi', 'kosong');
        // Kwitansi selalu per angsuran, dan hanya untuk angsuran yang sudah diverifikasi dengan bukti bayar.
        abort_unless($request->filled('payment_id'), 404);
        $collectivePayment = CollectivePayment::findOrFail($request->payment_id);
        abort_if((int) $collectivePayment->invoice_id !== (int) $invoice->id, 404);
        abort_unless($collectivePayment->status === 'verified' && $collectivePayment->proof_path, 403,
            'Kwitansi hanya bisa dibuat untuk angsuran yang sudah diverifikasi dan punya bukti pembayaran.');

        $pdf      = Pdf::loadView('pdf.kwitansi-kolektif', compact('invoice', 'collectivePayment', 'versi'))
            ->setPaper('A4');
        $filename = 'Kwitansi_' . str_replace('/', '-', $invoice->invoice_number)
            . ($collectivePayment ? '-Angsuran' . $collectivePayment->installment_number : '')
            . '_' . $versi . '.pdf';

        return $pdf->download($filename);
    }

    /** Riwayat angsuran, verifikasi bukti, dan unduh kwitansi satu invoice kolektif. */
    public function kolektifAngsuran(Invoice $invoice)
    {
        $invoice->load('collectivePayments.verifier', 'tuk');

        return view('bendahara.payments.kolektif-angsuran', [
            'invoice'            => $invoice,
            'tuk'                => $invoice->tuk,
            'collectivePayments' => $invoice->collectivePayments,
        ]);
    }

    public function kolektifAngsuranStore(Request $request, Invoice $invoice)
    {
        $request->validate([
            'amount'   => 'required|numeric|min:1',
            'due_date' => 'nullable|date',
            'notes'    => 'nullable|string',
            'proof'    => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',
        ], self::PESAN_BUKTI);

        $count = $invoice->collectivePayments()->count();

        if ($count >= 3) {
            return back()->with('error', 'Maksimal 3 angsuran per invoice.');
        }

        $allocated = $invoice->collectivePayments()->sum('amount');
        if (($allocated + $request->amount) > $invoice->total_amount) {
            return back()->with('error', 'Total angsuran melebihi total invoice.');
        }

        if ($request->hasFile('proof') && $invoice->status === 'draft') {
            return back()->with('error', 'Invoice masih draft. Kirim invoice ke TUK dulu sebelum mencatat pembayaran.');
        }

        $path = $request->hasFile('proof')
            ? $request->file('proof')->store('collective-payments/' . $invoice->id, 'private')
            : null;

        try {
            $payment = CollectivePayment::create([
                'invoice_id'         => $invoice->id,
                'tuk_id'             => $invoice->tuk_id,
                'batch_id'           => $invoice->batch_ids[0] ?? null,
                'installment_number' => $count + 1,
                'amount'             => $request->amount,
                'due_date'           => $request->due_date,
                'notes'              => $request->notes,
                'proof_path'         => $path,
                'proof_uploaded_at'  => $path ? now() : null,
                'status'             => 'pending',
            ]);
        } catch (\Throwable $e) {
            if ($path) {
                Storage::disk('private')->delete($path);
            }
            return back()->with('error', 'Angsuran TIDAK ditambahkan. ' . $this->alasanGagal($e));
        }

        if ($path) {
            \App\Services\AuditLogger::log('angsuran.bukti_bendahara', $payment,
                'Bendahara mencatat angsuran ke-' . $payment->installment_number . ' invoice ' . $invoice->invoice_number . ' beserta bukti bayar');
        }

        return redirect()->route('bendahara.payments.kolektif.angsuran.index', $invoice)
            ->with('success', 'Angsuran ke-' . ($count + 1) . ' berhasil ditambahkan.'
                . ($path ? ' Bukti sudah diunggah, periksa lalu tekan Acc untuk menerbitkan kwitansi.' : ''));
    }

    /** Penanda bukti yang sedang ditampilkan, dikirim ulang saat Acc/Tolak. */
    public static function tandaBukti(CollectivePayment $cp): string
    {
        return hash('sha256', $cp->id . '|' . $cp->proof_path . '|' . $cp->proof_uploaded_at?->toIso8601String());
    }

    private const PESAN_BUKTI = [
        'proof.required' => 'File bukti pembayaran wajib diunggah.',
        'proof.mimes'    => 'Format bukti harus JPG, PNG, atau PDF.',
        'proof.max'      => 'Ukuran bukti maksimal 5MB.',
    ];

    /** Bendahara mengunggah bukti bayar dari TUK untuk angsuran yang belum punya bukti / ditolak. */
    public function kolektifAngsuranUploadBukti(Request $request, CollectivePayment $payment)
    {
        $request->validate(['proof' => 'required|file|mimes:jpg,jpeg,png,pdf|max:5120'], self::PESAN_BUKTI);
        $path = $request->file('proof')->store('collective-payments/' . $payment->invoice_id, 'private');

        try {
            DB::transaction(function () use ($payment, $path) {
                $cp = CollectivePayment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
                if ($cp->invoice->status === 'draft') {
                    throw new \RuntimeException('Invoice masih draft. Kirim invoice ke TUK dulu.');
                }
                if (! ($cp->status === 'rejected' || ($cp->status === 'pending' && ! $cp->proof_path))) {
                    throw new \RuntimeException('Bukti hanya bisa diunggah untuk angsuran yang belum punya bukti atau yang ditolak.');
                }
                $lama = $cp->proof_path;
                $cp->update([
                    'proof_path'        => $path,
                    'proof_uploaded_at' => now(),
                    'status'            => 'pending',
                    'rejection_notes'   => null,
                ]);
                // Bukti lama tidak dihapus; jejaknya disimpan di audit.
                \App\Services\AuditLogger::logWajib('angsuran.bukti_bendahara', $cp,
                    'Bendahara mengunggah bukti bayar angsuran ke-' . $cp->installment_number . ' invoice ' . $cp->invoice->invoice_number,
                    ['bukti_baru' => $path, 'bukti_lama' => $lama]);
            });
        } catch (\Throwable $e) {
            Storage::disk('private')->delete($path);
            return back()->with('error', 'Bukti TIDAK tersimpan. ' . $this->alasanGagal($e));
        }

        return redirect()->route('bendahara.payments.kolektif.angsuran.index', $payment->invoice_id)
            ->with('success', 'Bukti angsuran ke-' . $payment->installment_number . ' diunggah. Periksa lalu tekan Acc untuk menerbitkan kwitansi.');
    }

    public function kolektifAngsuranVerify(Request $request, CollectivePayment $payment)
    {
        $request->validate(['action' => 'required|in:verify,reject', 'notes' => 'nullable|string', 'bukti' => 'required|string']);
        $verifikasi = $request->action === 'verify';

        try {
            DB::transaction(function () use ($payment, $verifikasi, $request) {
                // Dikunci supaya angsuran yang sama tidak diproses dua kali bersamaan.
                $cp = CollectivePayment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
                if ($cp->status !== 'pending') {
                    throw new \RuntimeException('Angsuran ini sudah diproses.');
                }
                if (! $cp->proof_path) {
                    throw new \RuntimeException('Belum ada bukti bayar.');
                }
                // Bukti bisa diganti TUK/admin selama menunggu: tolak bila bukan bukti yang tadi diperiksa.
                if (! hash_equals(self::tandaBukti($cp), (string) $request->input('bukti'))) {
                    throw new \RuntimeException('Bukti bayar sudah diganti sejak halaman dibuka. Muat ulang halaman dan periksa bukti terbaru.');
                }
                if ($cp->invoice->status === 'draft') {
                    throw new \RuntimeException('Invoice masih draft. Kirim invoice ke TUK dulu.');
                }

                if (! $verifikasi) {
                    $cp->update(['status' => 'rejected', 'rejection_notes' => $request->notes]);
                    return;
                }

                // Status angsuran & jurnal pelunasan disimpan bersama. Jurnal gagal → verifikasi dibatalkan.
                $cp->update(['status' => 'verified', 'verified_by' => Auth::id(), 'verified_at' => now()]);
                if (! \App\Models\JournalEntry::existsFor(CollectivePayment::class, $cp->id)) {
                    app(JournalService::class)->jurnalPiutangInvoiceLunas($cp->load('invoice'));
                }
                if ($cp->invoice->isFullyPaid()) {
                    $cp->invoice->update(['status' => 'paid']);
                }
            });
        } catch (\Throwable $e) {
            return back()->with('error', 'Angsuran TIDAK ' . ($verifikasi ? 'diverifikasi' : 'ditolak') . '. ' . $this->alasanGagal($e));
        }

        return redirect()->route('bendahara.payments.kolektif.angsuran.index', $payment->invoice_id)
            ->with('success', 'Angsuran ke-' . $payment->installment_number . ($verifikasi ? ' terverifikasi.' : ' ditolak.'));
    }

    /**
     * Hapus angsuran (mis. data uji coba). Hanya angsuran terakhir supaya penomoran tidak bolong.
     * Angsuran terverifikasi: jurnal pelunasannya ikut dihapus dan invoice "Lunas" kembali "Terkirim".
     */
    public function kolektifAngsuranHapus(Request $request, CollectivePayment $payment)
    {
        $request->validate(['alasan' => 'nullable|string|max:500']);
        $alasan = trim((string) $request->input('alasan'));

        try {
            [$nomor, $bukti] = DB::transaction(function () use ($payment, $alasan) {
                $cp  = CollectivePayment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
                $inv = Invoice::whereKey($cp->invoice_id)->lockForUpdate()->firstOrFail();

                $terakhir = (int) $inv->collectivePayments()->max('installment_number');
                if ((int) $cp->installment_number !== $terakhir) {
                    throw new \RuntimeException("Hanya angsuran terakhir (ke-{$terakhir}) yang bisa dihapus. Hapus dari yang paling akhir.");
                }

                if ($cp->status === 'verified' && $alasan === '') {
                    throw new \RuntimeException('Angsuran ini sudah terverifikasi. Alasan penghapusan wajib diisi.');
                }

                $jurnal = \App\Models\JournalEntry::where('ref_type', CollectivePayment::class)->where('ref_id', $cp->id)->pluck('id');
                app(JournalService::class)->hapusJurnal(CollectivePayment::class, $cp->id);

                $data = $cp->only(['installment_number', 'amount', 'due_date', 'status', 'proof_path', 'verified_by', 'verified_at', 'notes']);
                $cp->delete();

                $statusLama = $inv->status;
                if ($statusLama === 'paid' && ! $inv->fresh()->isFullyPaid()) {
                    $inv->update(['status' => 'sent']);
                }

                // Di dalam transaksi: kalau audit gagal dicatat, penghapusan ikut dibatalkan.
                \App\Services\AuditLogger::logWajib('angsuran.hapus', $inv,
                    "Angsuran ke-{$data['installment_number']} invoice {$inv->invoice_number} dihapus",
                    ['angsuran_id' => $payment->id, 'angsuran' => $data, 'alasan' => $alasan ?: null, 'jurnal_dihapus' => $jurnal->all(),
                     'status_invoice' => [$statusLama, $inv->status]]);

                // Bukti angsuran terverifikasi tetap disimpan sebagai bukti keuangan (dirujuk dari audit).
                return [$data['installment_number'], $data['status'] === 'verified' ? null : $data['proof_path']];
            });
        } catch (\Throwable $e) {
            return back()->with('error', 'Angsuran TIDAK dihapus. ' . $this->alasanGagal($e));
        }

        // File bukti dihapus setelah transaksi berhasil.
        if ($bukti && ! CollectivePayment::where('proof_path', $bukti)->exists()) {
            Storage::disk('private')->delete($bukti);
        }

        return redirect()->route('bendahara.payments.kolektif.angsuran.index', $payment->invoice_id)
            ->with('success', "Angsuran ke-{$nomor} dihapus.");
    }

    public function kolektifBuktiBayar(CollectivePayment $payment)
    {
        abort_if(!$payment->proof_path, 404);
        return Storage::disk('private')->download($payment->proof_path);
    }

    /**
     * Download invoice individu (bendahara side)
     */
    public function downloadInvoiceIndividu(\App\Models\Payment $payment)
    {
        $payment->load(['asesmen.skema', 'asesmen.tuk']);
        $asesmen = $payment->asesmen;

        $issuedAt = $payment->verified_at ?? now();

        $invoiceNumber = str_pad($asesmen->id, 5, '0', STR_PAD_LEFT)
            . '/LSP-KAP/KU.00.01/'
            . \Carbon\Carbon::parse($issuedAt)->format('n') . '/'
            . \Carbon\Carbon::parse($issuedAt)->format('Y');

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('pdf.invoice-individu', compact(
            'asesmen',
            'payment',
            'invoiceNumber'
        ))->setPaper('A4', 'portrait');

        return $pdf->download('Invoice_' . $asesmen->full_name . '_' . date('Ymd') . '.pdf');
    }

    /**
     * Download kwitansi individu (bendahara side)
     * ?versi=kosong atau ?versi=berisi
     */
    public function kwitansiIndividu(\App\Models\Payment $payment, \Illuminate\Http\Request $request)
    {
        abort_if($payment->status !== 'verified', 403, 'Pembayaran belum terverifikasi.');

        $payment->load(['asesmen.skema', 'asesmen.tuk']);
        $asesmen = $payment->asesmen;
        $versi   = $request->query('versi', 'berisi');

        $issuedAt = $payment->verified_at ?? now();

        $kwitansiNumber = str_pad($payment->id, 5, '0', STR_PAD_LEFT)
            . '/LSP-KAP/KEU.KM/'
            . \Carbon\Carbon::parse($issuedAt)->format('n') . '/'
            . \Carbon\Carbon::parse($issuedAt)->format('Y');

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('pdf.kwitansi-individu', compact(
            'asesmen',
            'payment',
            'kwitansiNumber',
            'versi'
        ))->setPaper('A4', 'portrait');

        $filename = 'Kwitansi_' . $asesmen->full_name . '_' . $versi . '_' . date('Ymd') . '.pdf';

        return $pdf->download($filename);
    }

        public function kolektifInvoiceUpdateNomor(Request $request, Invoice $invoice)
    {
        $request->validate([
            'invoice_number' => [
                'required',
                'string',
                'max:100',
                \Illuminate\Validation\Rule::unique('invoices', 'invoice_number')
                    ->ignore($invoice->id),
            ],
        ], [
            'invoice_number.required' => 'Nomor invoice wajib diisi.',
            'invoice_number.unique'   => 'Nomor invoice sudah digunakan oleh invoice lain.',
        ]);
 
        $invoice->update(['invoice_number' => $request->invoice_number]);
 
        return response()->json([
            'success'        => true,
            'invoice_number' => $invoice->invoice_number,
            'message'        => 'Nomor invoice berhasil diperbarui.',
        ]);
    }
}
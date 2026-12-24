<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Asesmen;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;

class AdminPraAsesmenController extends Controller
{
    /**
     * List asesi KOLEKTIF yang sudah diverifikasi TUK, menunggu penetapan biaya Admin
     * Grouped by BATCH
     */
    public function index(Request $request)
    {
        $showAll   = $request->boolean('semua');
        $excluded  = ['registered'];
        $relations = ['user', 'tuk', 'skema', 'schedule', 'aplsatu', 'apldua', 'frak01', 'frak04', 'beritaAcaraAsesi'];

        $mandiri = Asesmen::with([...$relations, 'payment'])
            ->where('is_collective', false)
            ->whereNotIn('status', $excluded)
            ->when(!$showAll, fn($q) => $q->belumUjikom())
            ->orderBy('created_at')
            ->get();

        // Batch "pra-asesmen menyusul" tetap tampil walau peserta masih 'registered'.
        $visibleStatus = fn($q) => $q->whereNotIn('status', $excluded)
            ->orWhere('pra_asesmen_menyusul', true);

        $activeBatchIds = Asesmen::where('is_collective', true)
            ->where($visibleStatus)
            ->belumUjikom()
            ->distinct()
            ->pluck('collective_batch_id');

        $batches = Asesmen::with($relations)
            ->where('is_collective', true)
            ->whereNotNull('collective_batch_id') // peserta "tanpa batch" tidak tampil sebagai batch
            ->where($visibleStatus)
            ->when(!$showAll, fn($q) => $q->whereIn('collective_batch_id', $activeBatchIds))
            ->orderBy('created_at')
            ->get()
            ->groupBy('collective_batch_id');

        return view('admin.pra-asesmen.index', compact('mandiri', 'batches', 'showAll'));
    }

    /**
     * Show batch detail untuk penetapan biaya
     */
    public function show(Asesmen $asesmen)
    {
        abort_if($asesmen->status !== 'data_completed', 404, 'Asesi ini tidak dalam status data_completed.');

        $asesmen->load(['user', 'tuk', 'skema']);

        return view('admin.pra-asesmen.show', compact('asesmen'));
    }

    public function process(Request $request, Asesmen $asesmen)
    {
        if ($asesmen->admin_started_at) {
            return redirect()->route('admin.praasesmen.index')
                ->with('warning', "Asesmen {$asesmen->full_name} sudah pernah dimulai sebelumnya.");
        }
 
        // ── Guard: asesi mandiri harus sudah bayar dan diverifikasi bendahara ──
        if (!$asesmen->is_collective) {
            $paymentVerified = $asesmen->payment && $asesmen->payment->status === 'verified';
            if (!$paymentVerified) {
                return redirect()->route('admin.praasesmen.index')
                    ->with('error', "Asesmen {$asesmen->full_name} belum melakukan pembayaran atau pembayaran belum diverifikasi oleh bendahara.");
            }
        }
 
        $request->validate([
            'notes' => 'nullable|string|max:1000',
        ]);
 
        $asesmen->update([
            'status'           => 'pra_asesmen_started',
            'admin_started_by' => auth()->id(),
            'admin_started_at' => now(),
        ]);
 
        Log::info("Admin #" . auth()->id() . " memulai asesmen untuk Asesmen #{$asesmen->id}");
 
        return redirect()->route('admin.praasesmen.index')
            ->with('success', "Asesmen untuk {$asesmen->full_name} berhasil dimulai!");
    }
    
    /**
     * Batch - Tetapkan biaya untuk seluruh batch kolektif dengan input nominal langsung
     */
    public function processBatch(Request $request)
    {

        $request->validate([
            'batch_id' => 'required|string',
            'notes'    => 'nullable|string|max:1000',
        ]);

        // Batch "pra-asesmen menyusul" boleh dimulai walau biodata belum lengkap.
        $asesmens = Asesmen::where('collective_batch_id', $request->batch_id)
            ->where(fn($q) => $q->where('status', 'data_completed')
                ->orWhere(fn($q2) => $q2->where('status', 'registered')
                    ->where('pra_asesmen_menyusul', true)))
            ->get();

        abort_if($asesmens->isEmpty(), 422, 'Tidak ada asesi yang bisa diproses dalam batch ini.');

        DB::beginTransaction();
        try {
            foreach ($asesmens as $asesmen) {
                $asesmen->update([
                    'status'           => 'pra_asesmen_started',
                    'admin_started_by' => auth()->id(),
                    'admin_started_at' => now(),
                ]);
            }
            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Batch start asesmen error: ' . $e->getMessage());
            return redirect()->back()->with('error', 'Terjadi kesalahan: ' . $e->getMessage());
        }

        Log::info("Admin #{auth()->id()} memulai asesmen batch {$request->batch_id}: {$asesmens->count()} asesi.");

        return redirect()->route('admin.praasesmen.index')
            ->with('success', "{$asesmens->count()} asesi dalam batch {$request->batch_id} berhasil dimulai!");
    }

/**
 * Show batch detail untuk penetapan biaya
 */
    public function showBatch(string $batchId)
    {
        $asesmens = Asesmen::with(['user', 'tuk', 'skema'])
            ->where('collective_batch_id', $batchId)
            ->get();

        abort_if($asesmens->isEmpty(), 404, 'Batch tidak ditemukan atau sudah diproses.');

        $firstBatch = $asesmens->first();

        return view('admin.pra-asesmen.batch-show', compact('batchId', 'asesmens', 'firstBatch'));
    }

/**
 * Process batch fee - SIMPLIFIED
 */
public function processBatchFee(Request $request)
{
    $request->validate([
        'batch_id' => 'required|string',
        'calculation_mode' => 'required|in:per_person,total',
        'asesmen_fee' => 'required|numeric|min:0',
        'training_fee' => 'nullable|numeric|min:0',
        'phase_1_amount' => 'nullable|numeric|min:0',
        'notes' => 'nullable|string',
    ]);

    $asesmens = Asesmen::where('collective_batch_id', $request->batch_id)
        ->where('is_collective', true)
        ->whereNotNull('tuk_verified_at')
        ->whereNull('admin_verified_at')
        ->get();

    if ($asesmens->isEmpty()) {
        return redirect()->route('admin.pra-asesmen.index')
            ->with('error', 'Tidak ada asesi yang perlu ditetapkan biaya');
    }

    $firstBatch = $asesmens->first();
    $paymentPhases = $firstBatch->payment_phases;
    $count = $asesmens->count();
    $trainingFee = $request->training_fee ?? 1500000;

    // Calculate fee per person
    if ($request->calculation_mode === 'per_person') {
        $feePerPerson = $request->asesmen_fee;
    } else { // total
        $feePerPerson = $request->asesmen_fee / $count;
    }

    DB::beginTransaction();
    try {
        $totalAmount = 0;

        foreach ($asesmens as $asesmen) {
            // Final fee = asesmen + training (if applicable)
            $finalFee = $feePerPerson;
            if ($asesmen->training_flag) {
                $finalFee += $trainingFee;
            }

            $updateData = [
                'fee_amount' => $finalFee,
                'admin_verified_by' => auth()->id(),
                'admin_verified_at' => now(),
                'status' => 'verified',
            ];

            // Calculate phases if two_phase
            if ($paymentPhases === 'two_phase') {
                $phase1Amount = $request->phase_1_amount ?? ($feePerPerson / 2);
                $phase2Amount = $finalFee - $phase1Amount;

                if ($phase1Amount > $finalFee || $phase1Amount < 0 || $phase2Amount < 0) {
                    throw new \Exception("Nominal fase tidak valid untuk peserta {$asesmen->full_name}!");
                }

                $updateData['phase_1_amount'] = $phase1Amount;
                $updateData['phase_2_amount'] = $phase2Amount;
            }

            $asesmen->update($updateData);
            $totalAmount += $finalFee;
        }

        DB::commit();

        Log::info("Batch fee setup for {$request->batch_id}: {$count} asesmens, Total: Rp {$totalAmount}. Notes: {$request->notes}");

        $message = "Batch berhasil ditetapkan biaya! {$count} asesi dengan total biaya Rp " . number_format($totalAmount, 0, ',', '.');

        return redirect()->route('admin.praasesmen.index')
            ->with('success', $message);

    } catch (\Exception $e) {
        DB::rollBack();
        Log::error('Batch fee setup error: ' . $e->getMessage());

        return redirect()->back()
            ->with('error', 'Terjadi kesalahan: ' . $e->getMessage());
    }
}

}
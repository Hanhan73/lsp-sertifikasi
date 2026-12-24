<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\PesanGagal;
use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Services\JournalService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class PaymentController extends Controller
{
    use PesanGagal;

    public function index(Request $request)
    {
        $query = Payment::with(['asesmen.user', 'asesmen.tuk', 'asesmen.skema'])
            ->orderBy('created_at', 'desc');

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('verification')) {
            if ($request->verification === 'auto') {
                $query->where('status', 'verified')->whereNull('verified_by');
            } elseif ($request->verification === 'manual') {
                $query->where('status', 'verified')->whereNotNull('verified_by');
            }
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->whereHas('asesmen', function ($q) use ($search) {
                $q->where('id', 'like', "%{$search}%")
                  ->orWhereHas('user', fn($u) => $u->where('name', 'like', "%{$search}%"))
                  ->orWhere('nik', 'like', "%{$search}%");
            });
        }

        $payments = $query->paginate(15)->withQueryString();

        $summary = [
            'pending'         => Payment::where('status', 'pending')->count(),
            'auto_verified'   => Payment::where('status', 'verified')->whereNull('verified_by')->count(),
            'manual_verified' => Payment::where('status', 'verified')->whereNotNull('verified_by')->count(),
            'rejected'        => Payment::where('status', 'rejected')->count(),
        ];

        return view('admin.payments.index', compact('payments', 'summary'));
    }

    /**
     * Halaman detail pembayaran (bukan AJAX modal).
     */
    public function show(Payment $payment)
    {
        $payment->load(['asesmen.user', 'asesmen.tuk', 'asesmen.skema', 'verifier']);

        return view('admin.payments.show', compact('payment'));
    }

    /**
     * Download / tampilkan bukti transfer via Laravel (bypass 403 symlink).
     */
    public function downloadBukti(Payment $payment)
    {
        abort_unless($payment->proof_path, 404, 'Tidak ada bukti transfer.');

        abort_unless(
            Storage::disk('private')->exists($payment->proof_path),
            404,
            'File bukti transfer tidak ditemukan.'
        );

        $ext      = pathinfo($payment->proof_path, PATHINFO_EXTENSION);
        $filename = 'bukti-' . $payment->asesmen->full_name . '-' . $payment->id . '.' . $ext;

        // Untuk gambar — tampilkan inline supaya langsung terlihat di halaman
        $imageExts = ['jpg', 'jpeg', 'png', 'webp'];
        if (in_array(strtolower($ext), $imageExts)) {
            $mime = Storage::disk('private')->mimeType($payment->proof_path);
            return response(Storage::disk('private')->get($payment->proof_path), 200, [
                'Content-Type'        => $mime,
                'Content-Disposition' => 'inline; filename="' . $filename . '"',
            ]);
        }

        // Untuk PDF dan lainnya — download
        return Storage::disk('private')->download($payment->proof_path, $filename);
    }

    /**
     * Verifikasi manual (backup dari Midtrans webhook).
     */
    public function verify(Request $request, Payment $payment)
    {
        $request->validate([
            'status' => 'required|in:verified,rejected',
            'notes'  => 'nullable|string',
        ]);

        if ($payment->status === 'verified' && $payment->verified_by === null) {
            return redirect()->route('admin.payments.index')
                ->with('warning', 'Pembayaran sudah terverifikasi otomatis oleh sistem.');
        }

        // Sudah ada jurnal pelunasan → tidak boleh ditolak, apa pun status tercatatnya
        $berjurnal = \App\Models\JournalEntry::existsFor(Payment::class, $payment->id);
        if ($request->status === 'rejected' && $berjurnal) {
            return back()->with('error', 'Pembayaran ini sudah tercatat di jurnal keuangan dan tidak bisa ditolak dari sini. Hubungi bendahara.');
        }

        // Status & jurnal disimpan bersama. Jurnal gagal → verifikasi dibatalkan.
        try {
            DB::transaction(function () use ($payment, $request) {
                $payment->update([
                    'status'      => $request->status,
                    'notes'       => trim(($payment->notes ?? '') . ' | Admin: ' . $request->notes),
                    'verified_by' => auth()->id(),
                    'verified_at' => $payment->verified_at ?? now(),
                ]);

                if ($request->status === 'verified') {
                    app(JournalService::class)->jurnalPembayaranTerverifikasi($payment->fresh());
                    $payment->asesmen->update(['status' => 'paid']);
                }
            });
        } catch (\Exception $e) {
            return back()->with('error', 'Pembayaran TIDAK diproses. ' . $this->alasanGagal($e));
        }

        $label = $request->status === 'verified' ? 'diverifikasi' : 'ditolak';

        return redirect()->route('admin.payments.show', $payment)
            ->with('success', "Pembayaran berhasil {$label}.");
    }
}
<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Asesmen;
use App\Services\SurveilansExcelService;
use App\Services\SurveilansService;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

/**
 * Surveilans pemegang sertifikat — sisi admin (lihat jawaban, verifikasi + TTD petugas, PDF, rekap).
 */
class SurveilansController extends Controller
{
    public function __construct(
        private SurveilansService $service,
        private SurveilansExcelService $excel,
    ) {}

    /** Isi modal "Detail Jawaban" (HTML partial). */
    public function detail(Asesmen $asesmen)
    {
        $asesmen->load(['surveilans.petugas', 'skema', 'user']);

        return view('admin.surveilans._detail', [
            'asesmen'    => $asesmen,
            'surveilans' => $asesmen->surveilans,
            'jawaban'    => $asesmen->surveilans?->jawaban ?? [],
            'cfg'        => config('surveilans'),
        ]);
    }

    /** Verifikasi jawaban + tanda tangan petugas surveilans (admin). */
    public function verifikasi(Request $request, Asesmen $asesmen)
    {
        $surveilans = $asesmen->surveilans;
        abort_unless($surveilans?->isSubmitted(), 404, 'Asesi belum mengisi formulir surveilans.');

        try {
            $this->service->verifikasi($surveilans, $request->only('petugas_surveilans', 'signature'), auth()->user());
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => collect($e->errors())->flatten()->first(),
                'errors'  => $e->errors(),
            ], 422);
        }

        \App\Services\AuditLogger::log('surveilans.verifikasi', $surveilans, "Verifikasi surveilans {$asesmen->full_name}", ['asesmen_id' => $asesmen->id, 'petugas' => $surveilans->fresh()->petugas_surveilans]);

        return response()->json(['success' => true, 'message' => 'Jawaban surveilans diverifikasi dan ditandatangani.']);
    }

    public function pdf(Request $request, Asesmen $asesmen)
    {
        abort_unless($asesmen->surveilans?->isSubmitted(), 404, 'Asesi belum mengisi formulir surveilans.');

        return $this->service->pdfResponse($asesmen, $request->boolean('preview'));
    }

    /** Rekap Excel per batch kolektif. */
    public function exportBatch(string $batchId)
    {
        $asesmens = Asesmen::with(['surveilans', 'beritaAcaraAsesi', 'skema'])
            ->where('collective_batch_id', $batchId)
            ->orderBy('full_name')
            ->get();
        abort_if($asesmens->isEmpty(), 404, 'Batch tidak ditemukan.');

        return $this->excel($asesmens, 'Rekap_Surveilans_' . $batchId);
    }

    /** Rekap Excel asesi mandiri per TUK. */
    public function exportMandiri(int $tukId)
    {
        $asesmens = Asesmen::with(['surveilans', 'beritaAcaraAsesi', 'skema'])
            ->where('is_collective', false)
            ->where(fn($q) => $q->where('assigned_tuk_id', $tukId)
                ->orWhere(fn($q2) => $q2->where('tuk_id', $tukId)->whereNull('assigned_tuk_id')))
            ->orderBy('full_name')
            ->get();
        abort_if($asesmens->isEmpty(), 404, 'Tidak ada asesi mandiri untuk TUK ini.');

        return $this->excel($asesmens, 'Rekap_Surveilans_Mandiri_TUK_' . $tukId);
    }

    /** Isi sheet ada di SurveilansExcelService (dipakai juga Manajer Mutu). */
    private function excel(Collection $asesmens, string $filename)
    {
        $ss = new Spreadsheet();
        $this->excel->tulisJawaban($ss->getActiveSheet()->setTitle('Surveilans'), $asesmens);

        return $this->excel->download($ss, $filename);
    }
}

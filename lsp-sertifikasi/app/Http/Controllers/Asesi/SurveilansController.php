<?php

namespace App\Http\Controllers\Asesi;

use App\Http\Controllers\Controller;
use App\Models\Asesmen;
use App\Services\SurveilansService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Formulir Surveilans Pemegang Sertifikat — sisi asesi (hanya miliknya sendiri).
 * Hanya info tambahan: tidak mengubah status/alur asesmen.
 */
class SurveilansController extends Controller
{
    public function __construct(private SurveilansService $service) {}

    /** Asesmen milik asesi yang login (pola sama dengan FR.AK.04). */
    private function asesmenSaya(): Asesmen
    {
        $asesmen = auth()->user()->asesmens()
            ->with(['skema', 'schedule', 'certificate', 'aplsatu', 'user', 'surveilans', 'beritaAcaraAsesi'])
            ->whereNotNull('schedule_id')
            ->latest()
            ->firstOrFail();

        // Asesi Belum Kompeten tidak mendapat formulir ini sama sekali.
        abort_if($asesmen->statusSurveilans() === Asesmen::SURVEILANS_HIDDEN, 404);

        return $asesmen;
    }

    public function show(Request $request)
    {
        $asesmen    = $this->asesmenSaya();
        $surveilans = $asesmen->surveilans;
        $bolehIsi   = $asesmen->canFillSurveilans();
        $modeEdit   = $bolehIsi && (!$surveilans?->isSubmitted() || $request->boolean('edit'));

        return view('asesi.surveilans.form', [
            'asesmen'      => $asesmen,
            'surveilans'   => $surveilans,
            'bolehIsi'     => $bolehIsi,
            'modeEdit'     => $modeEdit,
            'values'       => $this->service->initialValues($asesmen),
            'readonlyKeys' => $this->service->readonlyKeys($asesmen),
            'cfg'          => config('surveilans'),
        ]);
    }

    public function submit(Request $request)
    {
        $asesmen = $this->asesmenSaya();

        if (!$asesmen->canFillSurveilans()) {
            return response()->json(['success' => false, 'message' => config('surveilans.pesan_terkunci')], 403);
        }

        $sudahAda = (bool) $asesmen->surveilans?->isSubmitted();

        try {
            $response = $this->service->save($asesmen, $request->all(), auth()->user());
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Masih ada jawaban yang belum lengkap atau tidak valid.',
                'errors'  => $e->errors(),
            ], 422);
        }

        Log::info('[SURVEILANS] ' . ($sudahAda ? 'diubah' : 'disubmit'), [
            'surveilans_id' => $response->id,
            'asesmen_id'    => $asesmen->id,
        ]);

        return response()->json([
            'success' => true,
            'message' => $sudahAda ? 'Jawaban surveilans berhasil diperbarui.' : config('surveilans.pesan_konfirmasi'),
        ]);
    }

    public function pdf(Request $request)
    {
        $asesmen = $this->asesmenSaya();
        abort_unless($asesmen->surveilans?->isSubmitted(), 404, 'Formulir surveilans belum diisi.');

        return $this->service->pdfResponse($asesmen, $request->boolean('preview'));
    }
}

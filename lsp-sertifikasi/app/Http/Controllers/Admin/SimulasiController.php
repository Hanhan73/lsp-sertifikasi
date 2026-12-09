<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Asesor;
use App\Models\Schedule;
use App\Models\Skema;
use App\Models\Tuk;
use App\Services\DummyCheckpointService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

/**
 * Halaman "Akun Simulasi": monitoring akun dummy, lompat tahap (checkpoint),
 * dan persetujuan jadwal simulasi (tanpa Direktur & tanpa nomor SK).
 */
class SimulasiController extends Controller
{
    public function __construct(private DummyCheckpointService $service) {}

    public function index()
    {
        return view('admin.simulasi.index', $this->data() + [
            'skemas'      => Skema::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'checkpoints' => DummyCheckpointService::CHECKPOINTS,
        ]);
    }

    /** Data akun dummy — dipakai halaman ini & kartu ringkas di dashboard. */
    public function data(): array
    {
        $asesi = [];
        foreach (['mandiri' => 'Asesi Mandiri', 'kolektif' => 'Asesi Kolektif'] as $jenis => $label) {
            $user    = $this->service->akun($jenis);
            $asesmen = $this->service->asesmenOf($jenis)?->load([
                'skema', 'aplsatu', 'apldua', 'frak01', 'schedule.asesor', 'beritaAcaraAsesi', 'surveilans', 'user',
            ]);

            $asesi[$jenis] = [
                'label'      => $label,
                'email'      => DummyCheckpointService::EMAIL[$jenis],
                'user'       => $user,
                'asesmen'    => $asesmen,
                'checkpoint' => $this->service->checkpointSaatIni($asesmen),
                'dokumen'    => $asesmen ? [
                    'APL-01'       => (bool) $asesmen->aplsatu,
                    'APL-02'       => (bool) $asesmen->apldua,
                    'FR.AK.01'     => (bool) $asesmen->frak01,
                    'Jadwal'       => (bool) $asesmen->schedule_id,
                    'Berita Acara' => (bool) $asesmen->beritaAcaraAsesi,
                    'Surveilans'   => (bool) $asesmen->surveilans?->isSubmitted(),
                ] : [],
            ];
        }

        $tukUser    = $this->service->akun('tuk');
        $asesorUser = $this->service->akun('asesor');
        $tuk        = $tukUser ? Tuk::where('user_id', $tukUser->id)->first() : null;
        $asesor     = $asesorUser ? Asesor::where('user_id', $asesorUser->id)->first() : null;

        $jadwalDummy = $tuk
            ? Schedule::with(['skema', 'asesor', 'asesmens'])->where('tuk_id', $tuk->id)->latest('id')->get()
            : collect();

        return [
            'asesi'       => $asesi,
            'tuk'         => ['label' => 'TUK', 'email' => DummyCheckpointService::EMAIL['tuk'], 'user' => $tukUser, 'model' => $tuk],
            'asesor'      => ['label' => 'Asesor', 'email' => DummyCheckpointService::EMAIL['asesor'], 'user' => $asesorUser, 'model' => $asesor],
            'jadwalDummy' => $jadwalDummy,
        ];
    }

    public function lompat(Request $request)
    {
        $data = $request->validate([
            'jenis'      => ['required', Rule::in(['mandiri', 'kolektif'])],
            'checkpoint' => ['required', Rule::in(array_keys(DummyCheckpointService::CHECKPOINTS))],
            'skema_id'   => ['required_unless:checkpoint,kosong', 'nullable', 'integer', 'exists:skemas,id'],
        ]);

        try {
            $asesmen = $this->service->lompat($data['jenis'], $data['checkpoint'], (int) ($data['skema_id'] ?? 0), $request->user());
        } catch (\RuntimeException | \InvalidArgumentException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            Log::error('[Simulasi] lompat gagal: ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => 'Gagal: ' . $e->getMessage()], 500);
        }

        $label = DummyCheckpointService::CHECKPOINTS[$data['checkpoint']];
        \App\Services\AuditLogger::log('simulasi.lompat', $asesmen, "Asesi dummy {$data['jenis']} → {$label}", ['jenis' => $data['jenis'], 'checkpoint' => $data['checkpoint']]);

        return response()->json([
            'success' => true,
            'message' => $asesmen
                ? "Asesi dummy {$data['jenis']} sekarang di tahap \"{$label}\"."
                : "Asesmen asesi dummy {$data['jenis']} dihapus (Belum ada).",
        ]);
    }

    /** Jadwal simulasi yang dibuat lewat alur biasa disetujui di sini — tanpa Direktur, tanpa nomor SK. */
    public function setujuiJadwal(Request $request, Schedule $schedule)
    {
        abort_unless($schedule->isDummy(), 403, 'Hanya jadwal simulasi.');
        abort_unless($schedule->isPendingApproval(), 422, 'Jadwal ini sudah diproses.');

        $schedule->update([
            'approval_status' => 'approved',
            'approved_by'     => $request->user()->id,
            'approved_at'     => now(),
        ]);
        $schedule->asesmens()->update(['status' => 'scheduled']);
        \App\Services\AuditLogger::log('simulasi.setujui_jadwal', $schedule, "Setujui jadwal simulasi #{$schedule->id}");

        return response()->json(['success' => true, 'message' => 'Jadwal simulasi disetujui (tanpa nomor SK).']);
    }
}

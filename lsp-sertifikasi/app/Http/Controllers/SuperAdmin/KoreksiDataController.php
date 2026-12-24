<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\Asesmen;
use App\Models\Schedule;
use App\Models\Skema;
use App\Models\Tuk;
use App\Services\DataAsesiForm;
use App\Services\DataAsesiService;
use App\Services\KoreksiDataService;
use App\Services\KoreksiPratinjau;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * Koreksi Data: pengganti ubah manual di database. Semua aturan ada di KoreksiDataService.
 */
class KoreksiDataController extends Controller
{
    public const AKSI_ASESI  = ['skema', 'batch', 'jenis_mandiri', 'tuk', 'buka_dokumen', 'keluarkan'];
    public const AKSI_JADWAL = ['ubah_jadwal', 'batal_jadwal'];
    public const AKSI_BATCH  = ['keluarkan_batch', 'tuk_batch'];

    public function __construct(private KoreksiDataService $svc) {}

    public function index(Request $request)
    {
        $q = trim((string) $request->input('q'));
        $asesis = collect();
        $jadwals = collect();
        $batches = collect();

        if (mb_strlen($q) >= 2) {
            // Batch kolektif: cari dari ID batch, nama TUK, atau instansi peserta
            $batches = Asesmen::query()
                ->whereNotNull('collective_batch_id')
                ->where('collective_batch_id', 'not like', 'DUMMY-BATCH-%')
                ->whereIn('collective_batch_id', Asesmen::query()->select('collective_batch_id')
                    ->whereNotNull('collective_batch_id')
                    ->where(fn ($w) => $w->where('collective_batch_id', 'like', "%{$q}%")
                        ->orWhere('institution', 'like', "%{$q}%")
                        ->orWhereHas('tuk', fn ($t) => $t->where('name', 'like', "%{$q}%"))))
                ->selectRaw("collective_batch_id, MIN(tuk_id) as tuk_id, MIN(skema_id) as skema_id, COUNT(*) as jumlah, "
                    . "SUM(CASE WHEN status = 'registered' THEN 1 ELSE 0 END) as terdaftar, MAX(created_at) as terakhir")
                ->groupBy('collective_batch_id')->orderByDesc('terakhir')->limit(20)->get();
            $tukNama   = Tuk::whereIn('id', $batches->pluck('tuk_id'))->pluck('name', 'id');
            $skemaNama = Skema::whereIn('id', $batches->pluck('skema_id'))->pluck('name', 'id');
            $batches->each(function ($b) use ($tukNama, $skemaNama) {
                $b->tuk_nama   = $tukNama[$b->tuk_id] ?? '-';
                $b->skema_nama = $skemaNama[$b->skema_id] ?? '-';
            });

            $asesis = Asesmen::with(['skema', 'tuk', 'user'])
                ->where(fn ($w) => $w->where('full_name', 'like', "%{$q}%")
                    ->orWhere('email', 'like', "%{$q}%")
                    ->orWhere('nik', 'like', "%{$q}%")
                    ->orWhereHas('user', fn ($u) => $u->where('email', 'like', "%{$q}%")))
                ->latest('id')->limit(20)->get();

            $jadwals = Schedule::with(['tuk', 'skema', 'asesor'])
                ->whereIn('approval_status', ['approved', 'cancelled'])
                ->where(fn ($w) => $w->where('sk_number', 'like', "%{$q}%")
                    ->orWhere('id', ctype_digit($q) ? (int) $q : 0)
                    ->orWhere('institution_name', 'like', "%{$q}%")
                    ->orWhereHas('tuk', fn ($t) => $t->where('name', 'like', "%{$q}%")))
                ->latest('assessment_date')->limit(20)->get();
        }

        $tanpaBatch = $this->svc->tanpaBatch();

        return view('super-admin.koreksi.index', compact('q', 'asesis', 'jadwals', 'batches', 'tanpaBatch'));
    }

    public function asesi(Asesmen $asesmen)
    {
        $asesmen->load(['skema', 'tuk', 'user', 'schedule', 'apldua', 'frak01', 'frak04', 'payments']);

        $skemas = Skema::orderBy('name')->get(['id', 'name', 'code']);
        $tuks   = Tuk::orderBy('name')->get(['id', 'name', 'code']);
        $batches = Asesmen::query()
            ->whereNotNull('collective_batch_id')
            ->where('collective_batch_id', '!=', (string) $asesmen->collective_batch_id)
            ->where('collective_batch_id', 'not like', 'DUMMY-BATCH-%')
            ->selectRaw('collective_batch_id, MIN(tuk_id) as tuk_id, MIN(skema_id) as skema_id, COUNT(*) as jumlah, MAX(created_at) as terakhir')
            ->groupBy('collective_batch_id')
            ->orderByDesc('terakhir')
            ->limit(300)
            ->get();
        $tukNama   = $tuks->pluck('name', 'id');
        $skemaNama = $skemas->pluck('name', 'id');

        return view('super-admin.koreksi.asesi', compact('asesmen', 'skemas', 'tuks', 'batches', 'tukNama', 'skemaNama'));
    }

    /** Ubah semua data asesi, per bagian. */
    public function data(Asesmen $asesmen, DataAsesiForm $form, DataAsesiService $data, string $bagian = 'biodata')
    {
        abort_unless(isset(DataAsesiForm::BAGIAN[$bagian]), 404);
        $asesmen->load(['user', 'tuk', 'skema']);

        $fields = $form->fields($asesmen, $bagian);

        return view('super-admin.koreksi.data', [
            'asesmen' => $asesmen,
            'bagian'  => $bagian,
            'fields'  => $fields,
            'versi'   => $data->versi($fields),
        ]);
    }

    public function dataPratinjau(Request $request, Asesmen $asesmen, string $bagian, DataAsesiService $data): JsonResponse
    {
        return response()->json($data->cek($asesmen, ...$this->masukanData($request, $bagian))->toArray());
    }

    public function dataSimpan(Request $request, Asesmen $asesmen, string $bagian, DataAsesiService $data): JsonResponse
    {
        $alasan = $this->alasan($request);

        try {
            $data->simpan($asesmen, ...$this->masukanData($request, $bagian), alasan: $alasan);
        } catch (RuntimeException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json(['success' => true, 'message' => 'Data asesi berhasil diubah dan tercatat di Audit Log.']);
    }

    public function jadwal(Schedule $schedule)
    {
        $schedule->load(['tuk', 'skema', 'asesor', 'asesmens', 'cancelledBy']);
        $cek = $this->svc->cekJadwal($schedule);

        return view('super-admin.koreksi.jadwal', compact('schedule', 'cek'));
    }

    /** Koreksi satu batch kolektif: keluarkan peserta dari batch, ganti TUK. */
    public function batch(string $batchId)
    {
        $anggota = $this->svc->anggota($batchId);
        abort_if($anggota->isEmpty(), 404, 'Batch tidak ditemukan.');

        $tuks     = Tuk::where('is_active', true)->whereDoesntHave('user', fn ($u) => $u->where('is_dummy', true))
            ->orderBy('name')->get(['id', 'name', 'code']);
        $invoices = \App\Models\Invoice::whereJsonContains('batch_ids', $batchId)->get();

        return view('super-admin.koreksi.batch', compact('batchId', 'anggota', 'tuks', 'invoices'));
    }

    public function pratinjau(Request $request): JsonResponse
    {
        return response()->json($this->cek($request)->toArray());
    }

    public function jalankan(Request $request): JsonResponse
    {
        $alasan = $this->alasan($request);

        $aksi = $request->input('aksi');
        abort_unless(in_array($aksi, [...self::AKSI_ASESI, ...self::AKSI_JADWAL, ...self::AKSI_BATCH], true), 422, 'Aksi tidak dikenal.');

        try {
            if (in_array($aksi, self::AKSI_BATCH, true)) {
                $batchId = (string) $request->input('batch_id');
                if ($aksi === 'keluarkan_batch') {
                    $n = $this->svc->jalankanKeluarkanBatch($batchId, $this->idsPeserta($request), $alasan);
                    return response()->json(['success' => true, 'message' => "{$n} peserta dikeluarkan dari batch (tanpa batch) dan tercatat di Audit Log."]);
                }
                $this->svc->jalankanTukBatch($batchId, (int) $request->input('tuk_id'), $alasan);
            } elseif (in_array($aksi, self::AKSI_JADWAL, true)) {
                $s = $this->schedule($request);
                match ($aksi) {
                    'ubah_jadwal'  => $this->svc->jalankanUbahJadwal($s, $this->dataJadwal($request), $alasan),
                    'batal_jadwal' => $this->svc->jalankanBatalJadwal($s, $alasan),
                };
            } else {
                $a = $this->asesmen($request);
                match ($aksi) {
                    'skema'         => $this->svc->jalankanSkema($a, (int) $request->input('skema_id'), $alasan),
                    'batch'         => $this->svc->jalankanBatch($a, (string) $request->input('batch_id'), $alasan),
                    'jenis_mandiri' => $this->svc->jalankanJenisMandiri($a, $alasan),
                    'tuk'           => $this->svc->jalankanTukMandiri($a, (int) $request->input('tuk_id'), $alasan),
                    'buka_dokumen'  => $this->svc->jalankanBukaDokumen($a, $request->boolean('apl02'), $request->boolean('frak01'), $alasan),
                    'keluarkan'     => $this->svc->jalankanKeluarkan($a, $request->boolean('reset_frak01'), $request->boolean('reset_apl02'), $alasan),
                };
            }
        } catch (RuntimeException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json(['success' => true, 'message' => 'Koreksi berhasil disimpan dan tercatat di Audit Log.']);
    }

    // ─────────────────────────────────────────────────────────────────

    private function cek(Request $request): KoreksiPratinjau
    {
        $aksi = $request->input('aksi');
        abort_unless(in_array($aksi, [...self::AKSI_ASESI, ...self::AKSI_JADWAL, ...self::AKSI_BATCH], true), 422, 'Aksi tidak dikenal.');

        if (in_array($aksi, self::AKSI_BATCH, true)) {
            $batchId = (string) $request->input('batch_id');

            return $aksi === 'keluarkan_batch'
                ? $this->svc->cekKeluarkanBatch($batchId, $this->idsPeserta($request))
                : $this->svc->cekTukBatch($batchId, (int) $request->input('tuk_id'));
        }

        if (in_array($aksi, self::AKSI_JADWAL, true)) {
            $s = $this->schedule($request);

            return match ($aksi) {
                'ubah_jadwal'  => $this->svc->cekUbahJadwal($s, $this->dataJadwal($request)),
                'batal_jadwal' => $this->svc->cekBatalJadwal($s),
            };
        }

        $a = $this->asesmen($request);

        return match ($aksi) {
            'skema'         => $this->svc->cekSkema($a, (int) $request->input('skema_id')),
            'batch'         => $this->svc->cekBatch($a, (string) $request->input('batch_id')),
            'jenis_mandiri' => $this->svc->cekJenisMandiri($a),
            'tuk'           => $this->svc->cekTukMandiri($a, (int) $request->input('tuk_id')),
            'buka_dokumen'  => $this->svc->cekBukaDokumen($a, $request->boolean('apl02'), $request->boolean('frak01')),
            'keluarkan'     => $this->svc->cekKeluarkan($a),
        };
    }

    private function alasan(Request $request): string
    {
        return $request->validate([
            'alasan' => 'required|string|min:10|max:500',
        ], [
            'alasan.required' => 'Alasan koreksi wajib diisi.',
            'alasan.min'      => 'Alasan minimal 10 karakter.',
        ])['alasan'];
    }

    private function masukanData(Request $request, string $bagian): array
    {
        abort_unless(isset(DataAsesiForm::BAGIAN[$bagian]), 404);

        return [
            'bagian'  => $bagian,
            'input'   => array_replace((array) $request->input('d', []), (array) $request->file('d', [])),
            'versi'   => (string) $request->input('versi'),
            'samakan' => $request->boolean('samakan'),
        ];
    }

    /** ID peserta dari form: "1,2,3" (input tersembunyi) atau array. @return int[] */
    private function idsPeserta(Request $request): array
    {
        $v = $request->input('asesmen_ids', []);
        $ids = is_array($v) ? $v : explode(',', (string) $v);

        return array_values(array_filter(array_map('intval', $ids)));
    }

    private function asesmen(Request $request): Asesmen
    {
        return Asesmen::findOrFail((int) $request->input('asesmen_id'));
    }

    private function schedule(Request $request): Schedule
    {
        return Schedule::findOrFail((int) $request->input('schedule_id'));
    }

    private function dataJadwal(Request $request): array
    {
        return $request->validate([
            'assessment_date' => 'required|date',
            'start_time'      => 'required|date_format:H:i',
            'end_time'        => 'required|date_format:H:i|after:start_time',
            'location_type'   => 'required|in:offline,online',
            'location'        => 'required|string|max:255',
            'meeting_link'    => 'nullable|url|max:500|required_if:location_type,online',
        ]);
    }
}

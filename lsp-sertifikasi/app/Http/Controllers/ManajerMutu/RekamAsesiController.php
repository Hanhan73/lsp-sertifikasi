<?php

namespace App\Http\Controllers\ManajerMutu;

use App\Http\Controllers\Admin\AdminBeritaAcaraController;
use App\Http\Controllers\Admin\AplController;
use App\Http\Controllers\Admin\FrAk01Controller;
use App\Http\Controllers\Admin\FrAk04Controller;
use App\Http\Controllers\Controller;
use App\Http\Controllers\ManajerSertifikasi\FrAk03ManajerController;
use App\Models\Asesmen;
use App\Models\Skema;
use App\Models\Tuk;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use ZipArchive;

/**
 * Rekaman Asesmen (hanya baca): TUK → batch / mandiri → asesi → dokumen asesmen.
 * PDF dibuat oleh generator yang sama dengan halaman admin, jadi isinya selalu identik.
 * Asesi simulasi tidak ditampilkan; surveilans ada di Rekap Surveillance.
 */
class RekamAsesiController extends Controller
{
    /** Dokumen per asesi: label + cara mengambil datanya. */
    public const DOKUMEN = [
        'apl01'        => 'APL-01',
        'apl02'        => 'APL-02',
        'frak01'       => 'FR.AK.01',
        'frak03'       => 'FR.AK.03',
        'frak04'       => 'FR.AK.04 (Banding)',
        'berita-acara' => 'Berita Acara',
    ];

    private const RELASI = ['aplsatu', 'apldua', 'frak01', 'frAk03', 'frak04', 'schedule.beritaAcara', 'skema'];

    public function index(Request $request)
    {
        $cari = trim((string) $request->query('q', ''));

        $perTuk = $this->asesmenQuery()
            ->selectRaw('tuk_id, COUNT(*) AS asesi, COUNT(DISTINCT collective_batch_id) AS batch, SUM(is_collective = 0) AS mandiri')
            ->groupBy('tuk_id')
            ->get()
            ->keyBy('tuk_id');

        $tuks = Tuk::whereIn('id', $perTuk->keys()->filter())->orderBy('name')->get(['id', 'code', 'name']);

        $hasilCari = mb_strlen($cari) >= 2
            ? $this->asesmenQuery()->with(['tuk:id,name', 'skema:id,name'])
                ->where(fn ($w) => $w->where('full_name', 'like', "%{$cari}%")->orWhere('nik', 'like', "%{$cari}%"))
                ->orderBy('full_name')->limit(50)->get()
            : collect();

        return view('manajer-mutu.rekam-asesi.index', compact('tuks', 'perTuk', 'cari', 'hasilCari'));
    }

    public function tuk(Request $request, Tuk $tuk)
    {
        $filter = [
            'skema_id' => ctype_digit((string) $request->query('skema_id')) ? (int) $request->query('skema_id') : null,
            'tahun'    => ctype_digit((string) $request->query('tahun')) ? (int) $request->query('tahun') : null,
        ];

        $semua = $this->asesmenQuery()->where('tuk_id', $tuk->id)->with(['skema:id,name', 'schedule:id,assessment_date'])->get();
        $tahunList = $semua->map(fn ($a) => $this->tahun($a))->unique()->sortDesc()->values();
        $skemas = Skema::whereIn('id', $semua->pluck('skema_id')->filter()->unique())->orderBy('name')->get(['id', 'name']);

        $tersaring = $semua
            ->when($filter['skema_id'], fn ($c) => $c->where('skema_id', $filter['skema_id']))
            ->when($filter['tahun'], fn ($c) => $c->filter(fn ($a) => $this->tahun($a) === $filter['tahun']));

        $batches = $tersaring->where('is_collective', true)->groupBy('collective_batch_id')
            ->map(fn (Collection $anggota, $id) => [
                'id'      => $id,
                'skema'   => $anggota->pluck('skema.name')->filter()->unique()->implode(', ') ?: '-',
                'tanggal' => $anggota->pluck('schedule.assessment_date')->filter()->min(),
                'jumlah'  => $anggota->count(),
            ])
            ->sortByDesc(fn ($b) => $b['tanggal']?->timestamp ?? 0)
            ->values();

        $mandiri = $tersaring->where('is_collective', false)->count();

        return view('manajer-mutu.rekam-asesi.tuk', compact('tuk', 'filter', 'tahunList', 'skemas', 'batches', 'mandiri'));
    }

    public function batch(Tuk $tuk, string $batch)
    {
        $asesmens = $this->asesmenQuery()->where('tuk_id', $tuk->id)->where('is_collective', true)
            ->where('collective_batch_id', $batch)->with(self::RELASI)->orderBy('full_name')->get();
        abort_if($asesmens->isEmpty(), 404);

        return view('manajer-mutu.rekam-asesi.asesi', [
            'tuk' => $tuk, 'judul' => "Batch {$batch}", 'asesmens' => $asesmens, 'controller' => $this,
        ]);
    }

    public function mandiri(Tuk $tuk)
    {
        $asesmens = $this->asesmenQuery()->where('tuk_id', $tuk->id)->where('is_collective', false)
            ->with(self::RELASI)->orderBy('full_name')->get();

        return view('manajer-mutu.rekam-asesi.asesi', [
            'tuk' => $tuk, 'judul' => 'Asesi Mandiri', 'asesmens' => $asesmens, 'controller' => $this,
        ]);
    }

    /** PDF satu dokumen; ?preview=1 untuk ditampilkan di jendela pratinjau. */
    public function dokumen(Request $request, Asesmen $asesmen, string $dokumen)
    {
        $this->pastikanBoleh($asesmen);
        abort_unless(isset(self::DOKUMEN[$dokumen]), 404);
        $asesmen->load(self::RELASI);
        abort_unless($this->ada($asesmen, $dokumen), 404, 'Dokumen ini belum ada.');

        return $this->pdf($request, $asesmen, $dokumen);
    }

    /** Semua dokumen satu asesi dalam satu ZIP. */
    public function zip(Request $request, Asesmen $asesmen)
    {
        $this->pastikanBoleh($asesmen);
        $asesmen->load(self::RELASI);

        $ada = array_filter(array_keys(self::DOKUMEN), fn ($d) => $this->ada($asesmen, $d));
        abort_if($ada === [], 404, 'Belum ada dokumen untuk asesi ini.');

        $tmp = tempnam(sys_get_temp_dir(), 'rekam');
        $zip = new ZipArchive();
        abort_unless($zip->open($tmp, ZipArchive::OVERWRITE) === true, 500, 'ZIP gagal dibuat.');

        // Generator PDF membaca ?preview; untuk ZIP selalu versi unduhan.
        $unduh = $request->duplicate(['preview' => 0]);
        foreach ($ada as $d) {
            try {
                $zip->addFromString(Str::slug(self::DOKUMEN[$d]) . '.pdf', $this->pdf($unduh, $asesmen, $d)->getContent());
            } catch (\Throwable $e) {
                Log::error("[RekamAsesi] {$d} asesmen #{$asesmen->id} gagal dibuat: " . $e->getMessage());
            }
        }
        $zip->close();

        $nama = 'Rekaman_Asesmen_' . Str::slug((string) $asesmen->full_name, '_') . '.zip';

        return response()->download($tmp, $nama, ['Content-Type' => 'application/zip'])->deleteFileAfterSend();
    }

    // ── Dipakai view ─────────────────────────────────────────────────────

    public function ada(Asesmen $a, string $dokumen): bool
    {
        return match ($dokumen) {
            'apl01'        => $a->aplsatu !== null,
            'apl02'        => $a->apldua !== null,
            'frak01'       => $a->frak01 !== null,
            'frak03'       => $a->frAk03?->isSubmitted() && $a->schedule_id,
            // Umpan balik & banding baru tampil setelah asesi submit + tanda tangan; draf disembunyikan.
            'frak04'       => $a->frak04?->status === 'submitted' && filled($a->frak04->ttd_asesi),
            'berita-acara' => $a->schedule?->beritaAcara !== null,
        };
    }

    /** Status singkat dokumen untuk lencana (draf, dikirim, …). */
    public function status(Asesmen $a, string $dokumen): ?string
    {
        $model = match ($dokumen) {
            'apl01' => $a->aplsatu, 'apl02' => $a->apldua, 'frak01' => $a->frak01,
            default => null,
        };

        return $model?->status;
    }

    // ── Pembantu ─────────────────────────────────────────────────────────

    private function pdf(Request $request, Asesmen $a, string $dokumen): Response
    {
        app()->instance('request', $request);

        return match ($dokumen) {
            'apl01'        => app(AplController::class)->pdfApl01($request, $a->aplsatu),
            'apl02'        => app(AplController::class)->pdfApl02($request, $a->apldua),
            'frak01'       => app(FrAk01Controller::class)->adminPdf($request, $a->frak01),
            'frak03'       => app(FrAk03ManajerController::class)->exportPdf($a->schedule, $a),
            'frak04'       => app(FrAk04Controller::class)->adminPdf($request, $a->frak04),
            'berita-acara' => $a->is_collective
                ? app(AdminBeritaAcaraController::class)->downloadBatch((string) $a->collective_batch_id, $request)
                : app(AdminBeritaAcaraController::class)->downloadMandiri($a),
        };
    }

    /** Asesi asli (bukan simulasi) yang sudah lewat tahap pembuatan akun. */
    private function asesmenQuery(): Builder
    {
        return Asesmen::query()->bukanDummy()->where('status', '!=', 'registered');
    }

    private function pastikanBoleh(Asesmen $a): void
    {
        abort_if($a->isDummy() || $a->status === 'registered', 404);
    }

    private function tahun(Asesmen $a): int
    {
        return (int) ($a->schedule?->assessment_date ?? $a->registration_date ?? $a->created_at)->format('Y');
    }
}

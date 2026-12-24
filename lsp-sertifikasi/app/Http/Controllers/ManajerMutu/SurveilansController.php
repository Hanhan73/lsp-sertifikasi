<?php

namespace App\Http\Controllers\ManajerMutu;

use App\Http\Controllers\Controller;
use App\Models\Asesmen;
use App\Models\Skema;
use App\Models\Tuk;
use App\Services\RekapSurveilansService;
use App\Services\SurveilansExcelService;
use App\Services\SurveilansService;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Rekap Surveillance Asesi — hanya membaca data surveilans_responses.
 * Verifikasi & TTD petugas tetap tugas admin (tidak ada route verifikasi di sini).
 */
class SurveilansController extends Controller
{
    private const PER_HALAMAN = 25;

    public function __construct(
        private RekapSurveilansService $rekap,
        private SurveilansService $service,
        private SurveilansExcelService $excel,
    ) {}

    public function index(Request $request)
    {
        $filter   = $this->rekap->filterDari($request);
        $asesmens = $this->rekap->asesmens($filter);
        $ringkas  = $this->rekap->ringkasan($asesmens);

        // Pencarian nama hanya menyaring tabel; kartu & ringkasan tetap mengikuti filter.
        $cari  = trim((string) $request->query('q', ''));
        $tabel = $cari === ''
            ? $asesmens
            : $asesmens->filter(fn(Asesmen $a) => str_contains(mb_strtolower((string) $a->full_name), mb_strtolower($cari)))->values();

        $halaman = LengthAwarePaginator::resolveCurrentPage();
        $paginator = new LengthAwarePaginator(
            $tabel->forPage($halaman, self::PER_HALAMAN)->values(),
            $tabel->count(),
            self::PER_HALAMAN,
            $halaman,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        return view('manajer-mutu.surveilans.index', [
            'filter'     => $filter,
            'cari'       => $cari,
            'ringkas'    => $ringkas,
            'asesmens'   => $paginator,
            'rekap'      => $this->rekap,
            'skemas'     => Skema::orderBy('name')->get(['id', 'name']),
            'tuks'       => Tuk::orderBy('name')->get(['id', 'name']),
            'tahunList'  => $this->rekap->daftarTahun(),
            'adaFilter'  => $filter !== $this->rekap->filterKosong(),
        ]);
    }

    /** Isi modal jawaban (read-only). */
    public function detail(Asesmen $asesmen)
    {
        $this->pastikanBolehDilihat($asesmen);
        $asesmen->load(['surveilans', 'skema', 'user']);

        return view('manajer-mutu.surveilans._detail', [
            'asesmen'    => $asesmen,
            'surveilans' => $asesmen->surveilans,
            'jawaban'    => $asesmen->surveilans->jawaban ?? [],
            'cfg'        => config('surveilans'),
        ]);
    }

    public function pdf(Request $request, Asesmen $asesmen)
    {
        $this->pastikanBolehDilihat($asesmen);

        return $this->service->pdfResponse($asesmen, $request->boolean('preview'));
    }

    /** Excel sesuai filter: sheet Ringkasan + Detail Jawaban. */
    public function export(Request $request)
    {
        $filter   = $this->rekap->filterDari($request);
        $asesmens = $this->rekap->asesmens($filter);
        $ringkas  = $this->rekap->ringkasan($asesmens);

        $ss = new Spreadsheet();
        $this->tulisRingkasan($ss->getActiveSheet()->setTitle('Ringkasan'), $filter, $ringkas);
        $this->excel->tulisJawaban($ss->createSheet()->setTitle('Detail Jawaban'), $asesmens);
        $ss->setActiveSheetIndex(0);

        return $this->excel->download($ss, 'Rekap_Surveillance_Asesi_' . now()->format('Ymd_His'));
    }

    // ── Helper ──────────────────────────────────────────────────────────

    /** Hanya asesi bukan dummy yang sudah mengisi. */
    private function pastikanBolehDilihat(Asesmen $asesmen): void
    {
        abort_if($asesmen->isDummy(), 404);
        abort_unless($asesmen->surveilans?->isSubmitted(), 404, 'Asesi belum mengisi formulir surveilans.');
    }

    private function tulisRingkasan(Worksheet $ws, array $filter, array $r): void
    {
        $angka = fn($v, $suffix = '') => $v === null ? '-' : $v . $suffix;
        $baris = 1;
        $tulis = function (array $nilai, bool $tebal = false) use ($ws, &$baris) {
            $this->excel->tulisBaris($ws, $baris, $nilai, tulisNol: true);
            if ($tebal) {
                $ws->getStyle("A{$baris}:F{$baris}")->getFont()->setBold(true);
            }
            $baris++;
        };
        $judul = function (string $teks) use ($ws, &$baris, $tulis) {
            $baris++;
            $tulis([$teks], true);
            $ws->getStyle('A' . ($baris - 1) . ':F' . ($baris - 1))->getFill()
                ->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('DCE6F1');
        };

        $tulis(['REKAP SURVEILLANCE ASESI'], true);
        $tulis(['Dicetak', now()->translatedFormat('d F Y H:i')]);
        $tulis(['Skema', $filter['skema_id'] ? (Skema::find($filter['skema_id'])?->name ?? '-') : 'Semua']);
        $tulis(['TUK', $filter['tuk_id'] ? (Tuk::find($filter['tuk_id'])?->name ?? '-') : 'Semua']);
        $tulis(['Tahun Uji Kompetensi', $filter['tahun'] ? (string) $filter['tahun'] : 'Semua']);
        $tulis(['Status Pengisian', RekapSurveilansService::PENGISIAN[$filter['pengisian']]]);
        $tulis(['Status Verifikasi', RekapSurveilansService::VERIFIKASI[$filter['verifikasi']]]);

        $judul('Ringkasan');
        $tulis(['Total asesi kompeten', $r['total']]);
        $tulis(['Sudah mengisi', $r['sudah'], $angka($r['persen_sudah'], '%')]);
        $tulis(['Belum mengisi', $r['belum']]);
        $tulis(['Terverifikasi', $r['terverifikasi']]);
        $tulis(['Rata-rata penerapan (skala 5)', $angka($r['rata_penerapan'])]);
        $tulis(['Rata-rata manfaat (skala 5)', $angka($r['rata_manfaat'])]);

        $judul('Ringkasan Jawaban (dari ' . $r['sudah'] . ' asesi yang sudah mengisi)');
        foreach ($r['jawaban'] as $p) {
            $tulis([($p['no'] ? $p['no'] . '. ' : '') . $p['label'], 'Jumlah', '%'], true);
            foreach ($p['opsi'] as $o) {
                $tulis(['   ' . $o['label'], $o['jumlah'], $angka($o['persen'], '%')]);
            }
        }

        $judul('Rekap per Skema');
        $tulis(['Skema', 'Total Kompeten', 'Sudah Mengisi', '%', 'Rata-rata Penerapan', 'Rata-rata Manfaat'], true);
        foreach ($r['per_skema'] as $s) {
            $tulis([$s['skema'], $s['total'], $s['sudah'], $angka($s['persen'], '%'), $angka($s['rata_penerapan']), $angka($s['rata_manfaat'])]);
        }

        $ws->getColumnDimension('A')->setWidth(60);
        foreach (['B', 'C', 'D', 'E', 'F'] as $col) {
            $ws->getColumnDimension($col)->setWidth(18);
        }
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Asesmen;
use App\Services\SurveilansService;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Surveilans pemegang sertifikat — sisi admin (lihat jawaban, verifikasi + TTD petugas, PDF, rekap).
 */
class SurveilansController extends Controller
{
    public function __construct(private SurveilansService $service) {}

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

    /** Satu baris per asesi (yang sudah mengisi), satu kolom per pertanyaan. */
    private function excel(Collection $asesmens, string $filename)
    {
        $questions = $this->service->questions();
        $headers   = ['No', 'Nama Asesi', 'Diisi Pertama', 'Terakhir Diubah'];
        foreach ($questions as $q) {
            if ($q['type'] === 'likert') {
                foreach ($q['statements'] as $i => $s) {
                    $headers[] = strtoupper($q['key'][0]) . ($i + 1) . '. ' . $s;
                }
            } elseif ($q['type'] === 'agree') {
                $headers[] = 'Pernyataan Responden';
            } else {
                $headers[] = (isset($q['no']) ? $q['no'] . '. ' : '') . $q['label'];
            }
        }
        $headers[] = 'Rata-rata Penerapan';
        $headers[] = 'Rata-rata Manfaat';
        $headers[] = 'Petugas Surveilans';
        $headers[] = 'Diverifikasi';

        $ss = new Spreadsheet();
        $ws = $ss->getActiveSheet()->setTitle('Surveilans');
        $ws->fromArray($headers, null, 'A1');

        $row = 2;
        foreach ($asesmens->filter(fn($a) => $a->surveilans?->isSubmitted())->values() as $i => $a) {
            $s    = $a->surveilans;
            $line = [$i + 1, $a->full_name, $s->submitted_at?->format('d/m/Y H:i'), $s->updated_at?->format('d/m/Y H:i')];
            foreach ($questions as $q) {
                $v = $s->jawab($q['key']);
                if ($q['type'] === 'likert') {
                    foreach (array_keys($q['statements']) as $idx) {
                        $line[] = $v[$idx] ?? null;
                    }
                } elseif ($q['type'] === 'agree') {
                    $line[] = $v ? 'Setuju' : '-';
                } else {
                    $line[] = is_array($v) ? implode('; ', $v) : $v;
                }
            }
            $line[] = $s->rata_penerapan;
            $line[] = $s->rata_manfaat;
            $line[] = $s->isVerified() ? $s->petugas_surveilans : null;
            $line[] = $s->isVerified() ? $s->diverifikasi_at->format('d/m/Y H:i') : 'Belum';
            $ws->fromArray($line, null, 'A' . $row++);
        }

        $lastCol = $ws->getHighestColumn();
        $ws->getStyle("A1:{$lastCol}1")->getFont()->setBold(true);
        $ws->getStyle("A1:{$lastCol}1")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('DCE6F1');
        $ws->getStyle("A1:{$lastCol}1")->getAlignment()->setWrapText(true)->setVertical('top');
        $ws->getRowDimension(1)->setRowHeight(60);
        foreach ($ws->getColumnIterator() as $col) {
            $ws->getColumnDimension($col->getColumnIndex())->setWidth(22);
        }
        $ws->freezePane('C2');

        $path = tempnam(sys_get_temp_dir(), 'surv');
        (new Xlsx($ss))->save($path);

        return response()->download($path, $filename . '.xlsx')->deleteFileAfterSend(true);
    }
}

<?php

namespace App\Services;

use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Pembuat Excel jawaban surveilans, dipakai bersama oleh admin (rekap per batch / TUK)
 * dan Manajer Mutu (Rekap Surveillance Asesi).
 */
class SurveilansExcelService
{
    public function __construct(private SurveilansService $service) {}

    /** Satu baris per asesi (yang sudah mengisi), satu kolom per pertanyaan. */
    public function tulisJawaban(Worksheet $ws, Collection $asesmens): void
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

        $this->tulisBaris($ws, 1, $headers);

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
            $this->tulisBaris($ws, $row++, $line);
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
    }

    /**
     * Tulis satu baris mulai kolom A. Default: nilai kosong (null, '', 0) dilewati, sama seperti
     * fromArray() bawaan yang dulu dipakai export admin. $tulisNol = true → hanya null yang dilewati.
     */
    public function tulisBaris(Worksheet $ws, int $row, array $values, bool $tulisNol = false): void
    {
        $col = 1;
        foreach ($values as $value) {
            if ($tulisNol ? $value !== null : $value != null) {
                $this->tulisSel($ws, $col, $row, $value);
            }
            $col++;
        }
    }

    /**
     * Teks yang diawali = + - @ disimpan sebagai teks, bukan formula
     * (jawaban asesi tidak boleh dieksekusi Excel). Nilai lain mengikuti pengikat bawaan.
     */
    public function tulisSel(Worksheet $ws, int $col, int $row, mixed $value): void
    {
        $cell = $ws->getCell([$col, $row]);
        if (is_string($value) && $value !== '' && in_array($value[0], ['=', '+', '-', '@'], true) && $value !== '-') {
            $cell->setValueExplicit($value, DataType::TYPE_STRING);
        } else {
            $cell->setValue($value);
        }
    }

    public function download(Spreadsheet $ss, string $filename)
    {
        $path = tempnam(sys_get_temp_dir(), 'surv');
        (new Xlsx($ss))->save($path);

        return response()->download($path, $filename . '.xlsx')->deleteFileAfterSend(true);
    }
}

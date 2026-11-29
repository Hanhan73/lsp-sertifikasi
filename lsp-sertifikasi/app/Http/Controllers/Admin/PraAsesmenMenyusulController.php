<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Imports\PraAsesmenMenyusulRowParser;
use App\Models\Asesmen;
use App\Services\PraAsesmenLspService;
use App\Services\PraAsesmenLspService as Lsp;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Pengisian dokumen pra-asesmen oleh LSP untuk batch "pra-asesmen menyusul":
 * impor massal Excel (template → pratinjau → konfirmasi).
 */
class PraAsesmenMenyusulController extends Controller
{
    private const TMP_DIR    = 'tmp/pra-asesmen-menyusul';
    private const CHUNK_SIZE = 200;

    public function __construct(private PraAsesmenLspService $service)
    {
    }

    // =========================================================================
    // IMPOR MASSAL
    // =========================================================================

    public function downloadTemplate(string $batchId)
    {
        $asesmens = $this->batchMenyusul($batchId)->load('user')->sortBy('full_name')->values();

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Pra-Asesmen Menyusul');
        $sheet->fromArray(PraAsesmenMenyusulRowParser::HEADERS, null, 'A1');
        $sheet->getStyle('A1:Q1')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => '1F4E79']],
        ]);

        // Kolom yang dipaksa teks agar NIK / kode tidak berubah jadi angka.
        $textCols = ['D' => 'nik', 'J' => 'phone', 'N' => 'city_code', 'O' => 'province_code'];

        foreach ($asesmens as $i => $a) {
            $r = $i + 2;
            $values = [
                'A' => $a->id,
                'B' => $a->full_name,
                'C' => $a->email ?? $a->user?->email,
                'E' => $a->birth_place,
                'F' => $a->birth_date?->format('d/m/Y'),
                'G' => $a->gender,
                'H' => $a->address,
                'K' => $a->education,
                'L' => $a->institution,
                'P' => $a->occupation,
                'Q' => $a->budget_source,
            ];
            foreach ($values as $col => $val) {
                $sheet->setCellValue("{$col}{$r}", $val);
            }
            foreach ($textCols as $col => $attr) {
                $sheet->setCellValueExplicit("{$col}{$r}", (string) ($a->{$attr} ?? ''), DataType::TYPE_STRING);
            }
        }

        foreach (range('A', 'Q') as $col) {
            $sheet->getColumnDimension($col)->setWidth($col === 'B' || $col === 'H' ? 32 : 18);
        }
        $sheet->freezePane('B2');

        $filename = 'template_pra_asesmen_menyusul_' . $batchId . '.xlsx';
        $tmpPath  = storage_path('app/' . Str::uuid() . '.xlsx');
        (new Xlsx($spreadsheet))->save($tmpPath);

        return response()->download($tmpPath, $filename)->deleteFileAfterSend(true);
    }

    public function previewImport(Request $request, string $batchId)
    {
        $asesmens = $this->batchMenyusul($batchId)->load(['aplsatu', 'apldua', 'frak01']);

        $request->validate([
            'file' => 'required|file|mimes:xlsx,xls|max:20480',
        ], [
            'file.required' => 'File Excel wajib diunggah.',
            'file.mimes'    => 'Format file harus .xlsx.',
        ]);

        $token = (string) Str::uuid();
        $request->file('file')->storeAs(self::TMP_DIR, "{$token}.xlsx", 'private');

        $rows = $this->parseFile($token, $asesmens->pluck('id'));
        $byId = $asesmens->keyBy('id');

        $rows = $rows->map(function ($row) use ($byId) {
            $a = $row['asesmen_id'] ? $byId[$row['asesmen_id']] : null;
            $row['nama']   = $a?->full_name ?? ($row['data']['full_name'] ?? '-');
            $row['status'] = match (true) {
                !empty($row['errors'])           => 'error',
                $a && $this->semuaTerkunci($a)   => 'dilewati',
                $a && $this->adaDokumen($a)      => 'menimpa',
                default                          => 'baru',
            };
            return $row;
        });

        return view('admin.pra-asesmen-menyusul.preview', [
            'batchId' => $batchId,
            'token'   => $token,
            'rows'    => $rows,
            'counts'  => $rows->countBy('status'),
        ]);
    }

    public function confirmImport(Request $request, string $batchId)
    {
        $asesmens = $this->batchMenyusul($batchId);
        $request->validate(['token' => 'required|uuid']);

        $token = $request->input('token');
        if (!Storage::disk('private')->exists(self::TMP_DIR . "/{$token}.xlsx")) {
            return redirect()->route('admin.asesi.batch.show', $batchId)
                ->with('error', 'File impor tidak ditemukan atau sudah diproses. Silakan unggah ulang.');
        }

        @set_time_limit(0);

        $rows  = $this->parseFile($token, $asesmens->pluck('id'));
        $valid = $rows->filter(fn($r) => empty($r['errors']) && $r['asesmen_id']);
        $byId  = $asesmens->keyBy('id');
        $admin = $request->user();

        $berhasil = 0;
        $dokumenDilewati = 0;

        foreach ($valid->chunk(self::CHUNK_SIZE) as $chunk) {
            DB::transaction(function () use ($chunk, $byId, $admin, &$berhasil, &$dokumenDilewati) {
                foreach ($chunk as $row) {
                    $result = $this->service->fillAll($byId[$row['asesmen_id']], $admin, $row['data']);
                    $dokumenDilewati += collect($result)->filter(fn($doc) => $doc === null)->count();
                    $berhasil++;
                }
            });
        }

        Storage::disk('private')->delete(self::TMP_DIR . "/{$token}.xlsx");

        $error = $rows->count() - $valid->count();
        Log::info('[PRA-ASESMEN-MENYUSUL] Impor selesai', [
            'batch_id' => $batchId, 'admin_id' => $admin->id,
            'berhasil' => $berhasil, 'dokumen_dilewati' => $dokumenDilewati, 'error' => $error,
        ]);

        $msg = "{$berhasil} peserta diproses.";
        if ($dokumenDilewati) {
            $msg .= " {$dokumenDilewati} dokumen dilewati (sudah diverifikasi atau tanggal lahir kosong untuk APL-01).";
        }
        if ($error) {
            $msg .= " {$error} baris error tidak diproses.";
        }

        return redirect()->route('admin.asesi.batch.show', $batchId)->with('success', $msg);
    }

    // =========================================================================
    // Helpers
    // =========================================================================

    /** Semua asesmen batch; 422 jika batch tidak ada atau bukan "pra-asesmen menyusul". */
    private function batchMenyusul(string $batchId): Collection
    {
        $asesmens = Asesmen::where('collective_batch_id', $batchId)->get();
        abort_if($asesmens->isEmpty(), 404, 'Batch tidak ditemukan.');
        abort_unless(
            $asesmens->contains(fn($a) => $a->isPraAsesmenMenyusul()),
            422,
            'Batch ini tidak ditandai "pra-asesmen menyusul".'
        );

        return $asesmens;
    }

    /** @return Collection<int, array{baris: int, asesmen_id: ?int, data: array, errors: string[]}> */
    private function parseFile(string $token, Collection $batchIds): Collection
    {
        $path  = Storage::disk('private')->path(self::TMP_DIR . "/{$token}.xlsx");
        $sheet = IOFactory::load($path)->getActiveSheet();
        // formatData=false → nilai mentah (NIK angka, tanggal serial) diolah parser.
        $raw     = $sheet->toArray(null, true, false, false);
        $headers = array_map(fn($h) => strtolower(trim((string) $h)), array_shift($raw) ?? []);
        $parser  = new PraAsesmenMenyusulRowParser();

        return collect($raw)
            ->map(fn($cells, $i) => ['baris' => $i + 2, 'cells' => $cells])
            ->filter(fn($r) => collect($r['cells'])->filter(fn($v) => $v !== null && trim((string) $v) !== '')->isNotEmpty())
            ->map(function ($r) use ($headers, $parser, $batchIds) {
                $assoc = [];
                foreach ($headers as $idx => $h) {
                    $assoc[$h] = $r['cells'][$idx] ?? null;
                }
                return ['baris' => $r['baris']] + $parser->parse($assoc, $batchIds);
            })
            ->values();
    }

    private function semuaTerkunci(Asesmen $a): bool
    {
        return collect([$a->aplsatu, $a->apldua, $a->frak01])
            ->every(fn($doc) => $doc && in_array($doc->status, Lsp::STATUS_TERKUNCI));
    }

    private function adaDokumen(Asesmen $a): bool
    {
        return (bool) ($a->aplsatu || $a->apldua || $a->frak01);
    }
}

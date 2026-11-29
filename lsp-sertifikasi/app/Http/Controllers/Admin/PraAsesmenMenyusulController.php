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
    // FORM PER ASESI
    // =========================================================================

    public function form(Request $request, Asesmen $asesmen)
    {
        $this->asesmenMenyusul($asesmen);
        $asesmen->load(['user', 'tuk', 'schedule', 'aplsatu.buktiKelengkapan', 'apldua.jawabans', 'frak01', 'skema.unitKompetensis.elemens']);

        $tab = in_array($request->query('tab'), ['apl01', 'apl02', 'frak01']) ? $request->query('tab') : 'apl01';
        $terkunci = fn($doc) => $doc && in_array($doc->status, Lsp::STATUS_TERKUNCI);

        return view('admin.pra-asesmen-menyusul.form', [
            'asesmen'    => $asesmen,
            'tab'        => $tab,
            'jawabanMap' => $asesmen->apldua?->jawabans->keyBy('elemen_id') ?? collect(),
            'lock'       => [
                'apl01'  => $terkunci($asesmen->aplsatu),
                'apl02'  => $terkunci($asesmen->apldua),
                'frak01' => $terkunci($asesmen->frak01),
            ],
            'buktiFlags' => Lsp::BUKTI_FLAGS,
        ]);
    }

    public function saveApl01(Request $request, Asesmen $asesmen)
    {
        $this->asesmenMenyusul($asesmen);

        $v = $request->validate([
            'nama_lengkap'           => 'required|string|max:255',
            'nik'                    => ['nullable', 'digits:16', \Illuminate\Validation\Rule::unique('asesmens', 'nik')->ignore($asesmen->id)],
            'tempat_lahir'           => 'nullable|string|max:100',
            'tanggal_lahir'          => 'required|date',
            'jenis_kelamin'          => 'required|in:Laki-laki,Perempuan',
            'alamat_rumah'           => 'nullable|string|max:1000',
            'kode_pos'               => 'nullable|string|max:10',
            'hp'                     => 'nullable|string|max:20',
            'email'                  => 'nullable|email|max:255',
            'kualifikasi_pendidikan' => 'nullable|string|max:100',
            'nama_institusi'         => 'nullable|string|max:255',
            'jabatan'                => 'nullable|string|max:255',
        ], [
            'nik.digits'             => 'NIK harus 16 digit.',
            'nik.unique'             => 'NIK sudah dipakai asesi lain.',
            'tanggal_lahir.required' => 'Tanggal lahir wajib diisi untuk APL-01.',
        ]);

        $data = array_filter([
            'full_name'   => $v['nama_lengkap'],
            'nik'         => $v['nik'] ?? null,
            'birth_place' => $v['tempat_lahir'] ?? null,
            'birth_date'  => $v['tanggal_lahir'],
            'gender'      => $v['jenis_kelamin'] === 'Perempuan' ? 'P' : 'L',
            'address'     => $v['alamat_rumah'] ?? null,
            'kode_pos'    => $v['kode_pos'] ?? null,
            'phone'       => $v['hp'] ?? null,
            'email'       => $v['email'] ?? null,
            'education'   => $v['kualifikasi_pendidikan'] ?? null,
            'institution' => $v['nama_institusi'] ?? null,
            'jabatan'     => $v['jabatan'] ?? null,
        ], fn($val) => $val !== null && $val !== '');

        $result = DB::transaction(function () use ($asesmen, $data, $request) {
            $this->service->updateBiodata($asesmen, $data);
            return $this->service->fillApl01($asesmen->refresh(), $request->user(), $data);
        });

        return $this->kembaliKeTab($asesmen, 'apl01', $result, 'APL-01');
    }

    /** Ubah status bukti kelengkapan APL-01 (semua baris sekaligus). */
    public function saveBukti(Request $request, Asesmen $asesmen)
    {
        $this->asesmenMenyusul($asesmen);
        $apl01 = $asesmen->aplsatu;
        abort_unless($apl01, 404, 'APL-01 belum dibuat.');

        if (in_array($apl01->status, Lsp::STATUS_TERKUNCI)) {
            return $this->kembaliKeTab($asesmen, 'apl01', null, 'Bukti kelengkapan APL-01');
        }

        $request->validate([
            'status'    => 'required|array',
            'status.*'  => 'required|in:Ada Memenuhi Syarat,Ada Tidak Memenuhi Syarat,Tidak Ada',
            'catatan'   => 'nullable|array',
            'catatan.*' => 'nullable|string|max:500',
        ]);

        // Hanya bukti milik APL-01 asesi ini yang diproses.
        foreach ($apl01->buktiKelengkapan()->whereIn('id', array_keys($request->input('status')))->get() as $bukti) {
            $bukti->update([
                'status'      => $request->input("status.{$bukti->id}"),
                'catatan'     => $request->input("catatan.{$bukti->id}"),
                'verified_by' => $request->user()->id,
                'verified_at' => now(),
            ]);
        }

        return $this->kembaliKeTab($asesmen, 'apl01', true, 'Bukti kelengkapan APL-01');
    }

    public function saveApl02(Request $request, Asesmen $asesmen)
    {
        $this->asesmenMenyusul($asesmen);

        $request->validate([
            'jawaban'   => 'required|array',
            'jawaban.*' => 'required|in:K,BK',
            'bukti'     => 'nullable|array',
            'bukti.*'   => 'nullable|string|max:1000',
        ]);

        $jawaban = [];
        foreach ($request->input('jawaban') as $elemenId => $value) {
            $jawaban[(int) $elemenId] = [
                'jawaban' => $value,
                'bukti'   => $request->input("bukti.{$elemenId}"),
            ];
        }

        $result = $this->service->fillApl02($asesmen, $request->user(), $jawaban);

        return $this->kembaliKeTab($asesmen, 'apl02', $result, 'APL-02');
    }

    public function saveFrAk01(Request $request, Asesmen $asesmen)
    {
        $this->asesmenMenyusul($asesmen);

        $rules = ['bukti_lainnya_keterangan' => 'nullable|string|max:255'];
        foreach (Lsp::BUKTI_FLAGS as $flag) {
            $rules[$flag] = 'nullable|boolean';
        }
        $request->validate($rules);

        $bukti = [];
        foreach (Lsp::BUKTI_FLAGS as $flag) {
            $bukti[$flag] = $request->boolean($flag);
        }

        $result = $this->service->fillFrAk01($asesmen, $request->user(), $bukti, $request->input('bukti_lainnya_keterangan'));

        return $this->kembaliKeTab($asesmen, 'frak01', $result, 'FR.AK.01');
    }

    public function uploadSignature(Request $request, Asesmen $asesmen)
    {
        $this->asesmenMenyusul($asesmen);
        $request->validate(['ttd' => 'required|file']);

        $this->service->saveSignature($asesmen, $request->file('ttd'), $request->user());

        return redirect()
            ->route('admin.pra-asesmen-menyusul.form', [$asesmen, 'tab' => $request->input('tab', 'apl01')])
            ->with('success', 'Tanda tangan asesi berhasil diunggah dan diterapkan ke dokumen yang belum diverifikasi.');
    }

    // =========================================================================
    // Helpers
    // =========================================================================

    private function asesmenMenyusul(Asesmen $asesmen): void
    {
        abort_unless($asesmen->isPraAsesmenMenyusul(), 404, 'Asesi ini bukan bagian dari batch pra-asesmen menyusul.');
    }

    private function kembaliKeTab(Asesmen $asesmen, string $tab, $result, string $label)
    {
        $redirect = redirect()->route('admin.pra-asesmen-menyusul.form', [$asesmen, 'tab' => $tab]);

        return $result
            ? $redirect->with('success', "{$label} berhasil disimpan (diisi oleh LSP).")
            : $redirect->with('error', "{$label} sudah diverifikasi dan tidak dapat diubah.");
    }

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

        $rows = collect($raw)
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

        return $this->tandaiNikBentrok($rows);
    }

    /**
     * asesmens.nik UNIQUE: NIK yang dobel di file atau sudah dipakai asesi lain
     * dijadikan error baris — supaya tidak menggagalkan satu chunk transaksi.
     */
    private function tandaiNikBentrok(Collection $rows): Collection
    {
        $nikRows = $rows->filter(fn($r) => isset($r['data']['nik']) && $r['asesmen_id']);
        $dobel   = $nikRows->countBy(fn($r) => $r['data']['nik'])->filter(fn($n) => $n > 1)->keys();

        $dipakai = Asesmen::whereIn('nik', $nikRows->pluck('data.nik')->unique())
            ->get(['id', 'nik'])
            ->groupBy('nik');

        return $rows->map(function ($r) use ($dobel, $dipakai) {
            $nik = $r['data']['nik'] ?? null;
            if (!$nik || !$r['asesmen_id']) {
                return $r;
            }
            if ($dobel->contains($nik)) {
                $r['errors'][] = "NIK {$nik} muncul lebih dari sekali di file.";
            } elseif (($dipakai[$nik] ?? collect())->contains(fn($a) => $a->id !== $r['asesmen_id'])) {
                $r['errors'][] = "NIK {$nik} sudah dipakai asesi lain.";
            }
            return $r;
        });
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

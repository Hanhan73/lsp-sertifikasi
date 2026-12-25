<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Asesmen;
use App\Models\Tuk;
use App\Models\Skema;
use App\Models\Schedule;
use App\Models\Certificate;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\DB;

/**
 * AsesmenController
 *
 * Mengelola:
 *  - Daftar semua asesi (dengan tab Per TUK)
 *  - Detail satu asesi (halaman + AJAX)
 *  - Batch detail per TUK
 *  - Export biodata batch ke Excel
 *  - Input hasil asesmen
 *  - Generate sertifikat
 */
class AsesmenController extends Controller
{
    // =========================================================
    // DAFTAR SEMUA ASESI
    // =========================================================

    public function index()
    {
        $asesmens = Asesmen::with(['user', 'tuk', 'assignedTuk', 'skema', 'payment', 'schedule'])
            ->orderBy('created_at', 'desc')
            ->get();

        $tuks = Tuk::withCount('asesmens')
            ->has('asesmens')
            ->orderBy('name')
            ->get();

        $searchIndex = $this->buildTukSearchIndex($asesmens);

        return view('admin.asesi.index', compact('asesmens', 'tuks', 'searchIndex'));
    }

    // =========================================================
    // DETAIL ASESI
    // =========================================================

    public function show(Asesmen $asesmen)
    {
        $asesmen->load([
            'user',
            'tuk',
            'skema.unitKompetensis.elemens.kuks',  // ← tambah .elemens.kuks
            'schedule.asesor',
            'registrar',
            'adminVerifier',
            'aplsatu.buktiKelengkapan',
            'apldua.jawabans',
            'frak01',
            'frak04',
            'certificate',
            'payment',
        ]);

        // Build jawabanMap untuk APL-02
        $jawabanMap = collect();
        if ($asesmen->apldua) {
            $jawabanMap = $asesmen->apldua->jawabans->keyBy('elemen_id');
        }

        $batchMembers = null;
        if ($asesmen->is_collective && $asesmen->collective_batch_id) {
            $batchMembers = Asesmen::with(['user', 'aplsatu', 'apldua', 'frak01', 'frak04'])
                ->where('collective_batch_id', $asesmen->collective_batch_id)
                ->get();
        }

        return view('admin.asesmen.show', compact('asesmen', 'batchMembers', 'jawabanMap'));
    }

    /**
     * JSON + rendered HTML untuk modal AJAX di halaman index.
     */
    public function detail(Asesmen $asesmen)
    {
        try {
            $asesmen->load([
                'user',
                'tuk',
                'assignedTuk',
                'assigner',
                'skema',
                'payment',
                'payments',
                'schedule',
                'certificate',
                'registrar',
                'assessorRegistrar',
                'tukVerifier',
                'assessor',
            ]);

            $html = view('admin.asesmens.partials.detail-modal', compact('asesmen'))->render();

            return response()->json(['success' => true, 'html' => $html]);
        } catch (\Exception $e) {
            Log::error('[ASESMEN][detail] ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Gagal memuat detail: ' . $e->getMessage(),
            ], 500);
        }
    }

    // =========================================================
    // BATCH DETAIL (per TUK)
    // =========================================================

    /**
     * Halaman detail batch kolektif.
     * Menampilkan status dokumen per asesi + progress APL-01/02, FR.AK.01/04.
     * Tombol "Mulai Asesmen" hanya muncul jika semua member berstatus data_completed.
     */
    public function batchShow(string $batchId)
    {
        $asesmens = Asesmen::with([
            'user',
            'tuk',
            'skema',
            'aplsatu',
            'apldua',
            'frak01',
            'frak04',
            'surveilans',
            'beritaAcaraAsesi',
            'registrar',
            'schedule.asesor',
        ])
            ->where('collective_batch_id', $batchId)
            ->orderBy('full_name')
            ->get();

        abort_if($asesmens->isEmpty(), 404, 'Batch tidak ditemukan.');

        $firstBatch = $asesmens->first();
        $skemas     = Skema::orderBy('name')->get(); // ← baru: untuk dropdown ganti skema

        $praMenyusul = $asesmens->contains(fn($a) => $a->isPraAsesmenMenyusul());

        // Batch menyusul boleh dimulai walau biodata belum lengkap.
        $allDataCompleted = $praMenyusul
            ? $asesmens->every(fn($a) => in_array($a->status, ['registered', 'data_completed']))
            : $asesmens->every(fn($a) => $a->status === 'data_completed');

        $dokumenMenyusul = $praMenyusul
            ? $asesmens->mapWithKeys(fn($a) => [$a->id => $a->statusDokumenMenyusul()])
            : collect();
        $asesmenStarted   = $asesmens->contains(
            fn($a) => !in_array($a->status, ['registered', 'data_completed'])
        );

        // Batch menyusul yang sudah dimulai tapi masih ada peserta tertinggal
        // (mis. ditambahkan TUK belakangan) — mereka perlu dimulai agar bisa dijadwalkan.
        $belumDimulai = ($praMenyusul && $asesmenStarted)
            ? $asesmens->filter(fn($a) => in_array($a->status, ['registered', 'data_completed']))->values()
            : collect();

        $docProgress = [
            'apl01'  => $asesmens->filter(fn($a) => $a->aplsatu !== null)->count(),
            'apl02'  => $asesmens->filter(fn($a) => $a->apldua  !== null)->count(),
            'frak01' => $asesmens->filter(fn($a) => $a->frak01  !== null)->count(),
            'frak04' => $asesmens->filter(fn($a) => $a->frak04  !== null)->count(),
            'total'  => $asesmens->count(),
        ];

        // Surveilans: info tambahan, penyebut hanya asesi Kompeten
        $surveilansProgress = app(\App\Services\SurveilansService::class)->progress($asesmens);

        $allDocsComplete = $docProgress['apl01']  === $docProgress['total']
            && $docProgress['apl02']  === $docProgress['total']
            && $docProgress['frak01'] === $docProgress['total'];

        // Jadwal dalam batch (dari schedule_id asesmens)
        $scheduleIds = $asesmens->pluck('schedule_id')->filter()->unique();
        $schedules   = \App\Models\Schedule::with(['beritaAcara', 'asesor', 'asesmens'])
            ->whereIn('id', $scheduleIds)
            ->orderBy('assessment_date')
            ->orderBy('start_time')
            ->get();

        // Asesi mandiri yang ada di jadwal yang sama dengan batch ini
        $mandiriDalamBatch = \App\Models\Asesmen::with(['schedule.asesor'])
            ->where('is_collective', false)
            ->whereIn('schedule_id', $scheduleIds)
            ->get();

        // SK Ujikom jika sudah ada
        $skUjikom = \App\Models\SkHasilUjikom::where('collective_batch_id', $batchId)->first();

        // Peserta kompeten dari BA dalam batch
        $pesertaKompeten = \App\Models\BeritaAcaraAsesi::with(['asesmen'])
            ->whereHas('beritaAcara', fn($q) => $q->whereIn('schedule_id', $scheduleIds))
            ->where('rekomendasi', 'K')
            ->whereHas('asesmen', fn($q) => $q->where('is_collective', true)
                ->where('collective_batch_id', $batchId))
            ->get()
            ->map(fn($baa) => $baa->asesmen)
            ->filter()
            ->values();

        return view('admin.asesi.batch-show', compact(
            'batchId',
            'asesmens',
            'firstBatch',
            'skemas', // ← baru
            'allDataCompleted',
            'asesmenStarted',
            'belumDimulai',
            'docProgress',
            'surveilansProgress',
            'allDocsComplete',
            'schedules',
            'mandiriDalamBatch',
            'skUjikom',
            'pesertaKompeten',
            'praMenyusul',
            'dokumenMenyusul'
        ));
    }

    /**
     * Aktifkan / nonaktifkan "pra-asesmen menyusul" untuk seluruh batch.
     */
    public function togglePraAsesmenMenyusul(Request $request, string $batchId)
    {
        $request->validate(['value' => 'required|boolean']);

        $value = $request->boolean('value');
        $count = Asesmen::setPraAsesmenMenyusulForBatch($batchId, $value);
        abort_if($count === 0, 404, 'Batch tidak ditemukan.');

        \Log::info('[PRA-ASESMEN-MENYUSUL] Toggle batch', [
            'batch_id' => $batchId,
            'value'    => $value,
            'admin_id' => auth()->id(),
        ]);

        return back()->with('success', $value
            ? "Pra-asesmen menyusul diaktifkan untuk {$count} peserta."
            : "Pra-asesmen menyusul dinonaktifkan untuk {$count} peserta.");
    }

    public function mandiriPerTuk(int $tukId)
    {
        $tuk = \App\Models\Tuk::findOrFail($tukId);

        // Asesi mandiri yang di-assign ke TUK ini (assigned_tuk_id),
        // atau yang tuk_id = TUK ini dan belum di-assign ke mana-mana
        $asesmens = Asesmen::with([
            'user',
            'tuk',
            'assignedTuk',
            'skema',
            'aplsatu',
            'apldua',
            'frak01',
            'frak04',
            'surveilans',
            'beritaAcaraAsesi',
            'schedule.asesor',
            'schedule.beritaAcara',
        ])
            ->where('is_collective', false)
            ->where(function ($q) use ($tukId) {
                $q->where('assigned_tuk_id', $tukId)
                    ->orWhere(function ($q2) use ($tukId) {
                        $q2->where('tuk_id', $tukId)
                            ->whereNull('assigned_tuk_id');
                    });
            })
            ->orderBy('full_name')
            ->get();

        abort_if($asesmens->isEmpty(), 404, 'Tidak ada asesi mandiri untuk TUK ini.');

        $schedules = $asesmens->pluck('schedule')
            ->filter()
            ->unique('id')
            ->sortBy(fn($s) => $s->assessment_date->format('Y-m-d') . ' ' . $s->start_time)
            ->values();

        $surveilansProgress = app(\App\Services\SurveilansService::class)->progress($asesmens);

        return view('admin.asesi.mandiri-per-tuk', compact('tuk', 'asesmens', 'schedules', 'surveilansProgress'));
    }


    // =========================================================
    // EXPORT BIODATA BATCH KE EXCEL
    // =========================================================

    /**
     * Export biodata semua peserta dalam satu batch ke file Excel (.xlsx).
     * Hanya data biodata awal (bukan APL-01).
     */
    public function exportBatchBiodata(string $batchId)
    {
        $asesmens = Asesmen::with(['user', 'tuk', 'skema'])
            ->where('collective_batch_id', $batchId)
            ->orderBy('full_name')
            ->get();

        abort_if($asesmens->isEmpty(), 404, 'Batch tidak ditemukan.');

        // Kolom sesuai form complete-data asesi
        $headers = [
            'No',
            // Data Pribadi
            'Nama Lengkap',
            'NIK',
            'Tempat Lahir',
            'Tanggal Lahir',
            'Jenis Kelamin',
            'Telepon/HP',
            'Email',
            'Alamat',
            'Kode Provinsi',
            'Kode Kota',
            // Data Pendidikan & Pekerjaan
            'Pendidikan Terakhir',
            'Pekerjaan',
            'Sumber Anggaran',
            'Asal Lembaga',
            // Data Sertifikasi
            'Skema Sertifikasi',
            'TUK',
            'Tanggal Pilihan',
            // Meta
            'Tanggal Daftar',
        ];

        $rows = [];
        foreach ($asesmens as $i => $a) {
            $rows[] = [
                $i + 1,
                // Data Pribadi
                $a->full_name ?? $a->user->name ?? '-',
                $a->nik ?? '-',
                $a->birth_place ?? '-',
                $a->birth_date ? $a->birth_date->format('d/m/Y') : '-',
                $a->gender === 'L' ? 'Laki-laki' : ($a->gender === 'P' ? 'Perempuan' : '-'),
                $a->phone ?? '-',
                $a->email ?? $a->user->email ?? '-',
                $a->address ?? '-',
                $a->province_code ?? '-',
                $a->city_code ?? '-',
                // Data Pendidikan & Pekerjaan
                $a->education ?? '-',
                $a->occupation ?? '-',
                $a->budget_source ?? '-',
                $a->institution ?? '-',
                // Data Sertifikasi
                $a->skema->name ?? '-',
                $a->tuk->name ?? '-',
                $a->preferred_date ? $a->preferred_date->format('d/m/Y') : '-',
                // Meta
                $a->registration_date ? $a->registration_date->format('d/m/Y') : '-',
            ];
        }

        // Gunakan PhpSpreadsheet jika tersedia, fallback ke CSV
        if (class_exists(\PhpOffice\PhpSpreadsheet\Spreadsheet::class)) {
            return $this->exportAsXlsx($batchId, $headers, $rows);
        }

        return $this->exportAsCsv($batchId, $headers, $rows);
    }

    private function exportAsXlsx(string $batchId, array $headers, array $rows)
    {
        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Biodata Peserta');

        // Header row
        $sheet->fromArray($headers, null, 'A1');

        // Style header
        $headerStyle = [
            'font'      => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill'      => ['fillType' => 'solid', 'startColor' => ['rgb' => '2563EB']],
            'alignment' => ['horizontal' => 'center'],
        ];
        $lastCol = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(count($headers));
        $sheet->getStyle("A1:{$lastCol}1")->applyFromArray($headerStyle);

        // Data rows
        foreach ($rows as $i => $row) {
            $sheet->fromArray($row, null, 'A' . ($i + 2));
        }

        // Auto-width kolom
        foreach (range('A', $lastCol) as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        // Freeze row pertama
        $sheet->freezePane('A2');

        $writer   = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
        $filename = 'biodata_batch_' . $batchId . '_' . date('Ymd') . '.xlsx';
        $tmpPath  = storage_path('app/tmp_' . $filename);

        $writer->save($tmpPath);

        return response()->download($tmpPath, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    private function exportAsCsv(string $batchId, array $headers, array $rows)
    {
        $filename = 'biodata_batch_' . $batchId . '_' . date('Ymd') . '.csv';

        $callback = function () use ($headers, $rows) {
            $handle = fopen('php://output', 'w');
            // BOM untuk Excel agar baca UTF-8 dengan benar
            fprintf($handle, chr(0xEF) . chr(0xBB) . chr(0xBF));
            fputcsv($handle, $headers, ';');
            foreach ($rows as $row) {
                fputcsv($handle, $row, ';');
            }
            fclose($handle);
        };

        return response()->stream($callback, 200, [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }

    // =========================================================
    // INPUT HASIL ASESMEN
    // =========================================================

    public function assessments()
    {
        $asesmens = Asesmen::with(['user', 'tuk', 'skema', 'schedule'])
            ->whereIn('status', ['pre_assessment_completed', 'scheduled'])
            ->get();

        return view('admin.asesmens.assessments', compact('asesmens'));
    }

    public function inputHasil(Request $request, Asesmen $asesmen)
    {
        $request->validate([
            'result'       => 'required|in:kompeten,belum_kompeten',
            'result_notes' => 'nullable|string',
        ]);

        $asesmen->update([
            'result'       => $request->result,
            'result_notes' => $request->result_notes,
            'assessed_by'  => auth()->id(),
            'assessed_at'  => now(),
            'status'       => 'assessed',
        ]);

        if ($request->result === 'kompeten') {
            $this->generateCertificate($asesmen);
        }

        return redirect()->route('admin.assessments')
            ->with('success', 'Hasil asesmen berhasil disimpan!');
    }

    // =========================================================
    // RENAME BATCH
    // =========================================================

    /**
     * Rename batch — update collective_batch_id semua member dalam batch.
     * Format baru: <NAMA_BARU>-<TUK_CODE>-<SUFFIX_LAMA>
     * Suffix (kode unik di ujung) tetap dipertahankan agar tidak ada duplikasi.
     */
    public function renameBatch(Request $request, string $batchId)
    {
        $request->validate([
            'batch_name' => 'required|string|max:50',
        ]);

        // Ambil semua asesmen dalam batch ini
        $asesmens = Asesmen::where('collective_batch_id', $batchId)->get();
        abort_if($asesmens->isEmpty(), 404, 'Batch tidak ditemukan.');

        // Ekstrak suffix (bagian terakhir setelah '-') agar suffix unik tetap dipakai
        // Format lama: NAMA-TUKCODE-SUFFIX6CHAR
        // Kita ambil 6 karakter terakhir sebagai suffix
        $suffix = substr($batchId, -6);
        // Ambil kode TUK dari asesmen
        $tukCode = $asesmens->first()->tuk->code ?? 'LSP';

        // Buat batch ID baru
        $newSlug    = strtoupper(\Illuminate\Support\Str::slug($request->batch_name, '-'));
        $newBatchId = $newSlug . '-' . strtoupper($tukCode) . '-' . strtoupper($suffix);

        // Cek tidak ada batch lain dengan ID yang sama
        if ($newBatchId !== $batchId && Asesmen::where('collective_batch_id', $newBatchId)->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'Nama batch sudah digunakan. Silakan pilih nama lain.',
            ], 422);
        }

        // Update semua member batch
        \Illuminate\Support\Facades\DB::transaction(function () use ($asesmens, $newBatchId) {
            foreach ($asesmens as $asesmen) {
                $asesmen->update(['collective_batch_id' => $newBatchId]);
            }
        });

        \Illuminate\Support\Facades\Log::info(
            "Admin #{auth()->id()} renamed batch '{$batchId}' → '{$newBatchId}'"
        );

        return response()->json([
            'success'      => true,
            'message'      => 'Nama batch berhasil diubah.',
            'new_batch_id' => $newBatchId,
        ]);
    }

    // =========================================================
    // CHANGE SKEMA BATCH
    // =========================================================

    /**
     * Ganti skema untuk seluruh member dalam batch kolektif.
     * Diblok kalau ada peserta yang sudah dijadwalkan/diases/tersertifikasi,
     * karena FR.AK.01/04, jadwal, dan unit kompetensi sudah terikat ke skema lama.
     */
    public function changeBatchSkema(Request $request, string $batchId)
    {
        $request->validate([
            'skema_id' => ['required', \Illuminate\Validation\Rule::exists('skemas', 'id')->where('is_active', true)],
        ], ['skema_id.exists' => 'Skema ini tidak berlaku.']);

        $asesmens = Asesmen::where('collective_batch_id', $batchId)->get();
        abort_if($asesmens->isEmpty(), 404, 'Batch tidak ditemukan.');

        $lockedStatuses = ['scheduled', 'pre_assessment_completed', 'assessed', 'certified'];
        if ($asesmens->contains(fn($a) => in_array($a->status, $lockedStatuses))) {
            return response()->json([
                'success' => false,
                'message' => 'Skema tidak bisa diubah karena sebagian/semua peserta sudah dijadwalkan atau diases.',
            ], 422);
        }

        $newSkema = Skema::find($request->skema_id);

        DB::transaction(function () use ($asesmens, $request) {
            foreach ($asesmens as $asesmen) {
                $asesmen->update(['skema_id' => $request->skema_id]);
            }
        });

        Log::info(
            "Admin #" . auth()->id() . " changed skema for batch '{$batchId}' → skema #{$request->skema_id} ({$newSkema->name})"
        );

        return response()->json([
            'success'    => true,
            'message'    => 'Skema batch berhasil diubah.',
            'skema_id'   => $newSkema->id,
            'skema_name' => $newSkema->name ?? '-',
        ]);
    }

    // =========================================================
    // EXPORT SEMUA BIODATA ASESI
    // =========================================================

    /**
     * Export biodata semua asesi (atau hasil filter) ke Excel/CSV.
     *
     * Query params yang didukung:
     *   ?status=   → filter by status
     *   ?type=     → mandiri | collective
     *   ?tuk_id=   → filter by TUK
     *   ?skema_id= → filter by Skema
     */
    public function exportAllBiodata(Request $request)
    {
        $query = Asesmen::with(['user', 'tuk', 'skema'])
            ->orderBy('registration_date', 'desc');

        // Filter opsional via query string
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        if ($request->input('type') === 'mandiri') {
            $query->where('is_collective', false);
        } elseif ($request->input('type') === 'collective') {
            $query->where('is_collective', true);
        }
        if ($request->filled('tuk_id')) {
            $query->where('tuk_id', $request->tuk_id);
        }
        if ($request->filled('skema_id')) {
            $query->where('skema_id', $request->skema_id);
        }

        $asesmens = $query->get();

        $headers = [
            'No',
            // Data Pribadi
            'Nama Lengkap',
            'NIK',
            'Tempat Lahir',
            'Tanggal Lahir',
            'Jenis Kelamin',
            'Telepon/HP',
            'Email',
            'Alamat',
            'Kode Provinsi',
            'Kode Kota',
            // Pendidikan & Pekerjaan
            'Pendidikan Terakhir',
            'Pekerjaan',
            'Sumber Anggaran',
            'Asal Lembaga',
            // Sertifikasi
            'Skema Sertifikasi',
            'TUK',
            'Tanggal Pilihan',
            'Ikut Pelatihan',
            // Meta
            'Jenis Pendaftaran',
            'Batch ID',
            'Status',
            'Tanggal Daftar',
        ];

        $rows = [];
        foreach ($asesmens as $i => $a) {
            $rows[] = [
                $i + 1,
                $a->full_name ?? $a->user->name ?? '-',
                $a->nik ?? '-',
                $a->birth_place ?? '-',
                $a->birth_date ? $a->birth_date->format('d/m/Y') : '-',
                $a->gender === 'L' ? 'Laki-laki' : ($a->gender === 'P' ? 'Perempuan' : '-'),
                $a->phone ?? '-',
                $a->email ?? $a->user->email ?? '-',
                $a->address ?? '-',
                $a->province_code ?? '-',
                $a->city_code ?? '-',
                $a->education ?? '-',
                $a->occupation ?? '-',
                $a->budget_source ?? '-',
                $a->institution ?? '-',
                $a->skema->name ?? '-',
                $a->tuk->name ?? '-',
                $a->preferred_date ? $a->preferred_date->format('d/m/Y') : '-',
                $a->training_flag ? 'Ya' : 'Tidak',
                $a->is_collective ? 'Kolektif' : 'Mandiri',
                $a->collective_batch_id ?? '-',
                $a->status_label ?? $a->status,
                $a->registration_date ? $a->registration_date->format('d/m/Y') : '-',
            ];
        }

        $suffix   = date('Ymd_His');
        $filename = 'biodata_semua_asesi_' . $suffix;

        if (class_exists(\PhpOffice\PhpSpreadsheet\Spreadsheet::class)) {
            return $this->exportAllAsXlsx($filename, $headers, $rows, $asesmens->count());
        }

        return $this->exportAllAsCsv($filename, $headers, $rows);
    }

    private function exportAllAsXlsx(string $filename, array $headers, array $rows, int $total)
    {
        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet       = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Biodata Asesi');

        // Header row
        $sheet->fromArray($headers, null, 'A1');

        $lastCol = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(count($headers));

        $sheet->getStyle("A1:{$lastCol}1")->applyFromArray([
            'font'      => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill'      => ['fillType' => 'solid', 'startColor' => ['rgb' => '2563EB']],
            'alignment' => ['horizontal' => 'center'],
        ]);

        // Data rows
        foreach ($rows as $i => $row) {
            $sheet->fromArray($row, null, 'A' . ($i + 2));
        }

        // Zebra striping (opsional, tiap baris genap)
        for ($r = 2; $r <= $total + 1; $r += 2) {
            $sheet->getStyle("A{$r}:{$lastCol}{$r}")->applyFromArray([
                'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => 'F0F4FF']],
            ]);
        }

        // Auto-width
        foreach (range('A', $lastCol) as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $sheet->freezePane('A2');

        $writer  = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
        $tmpPath = storage_path('app/tmp_' . $filename . '.xlsx');
        $writer->save($tmpPath);

        return response()->download($tmpPath, $filename . '.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    private function exportAllAsCsv(string $filename, array $headers, array $rows)
    {
        $callback = function () use ($headers, $rows) {
            $handle = fopen('php://output', 'w');
            fprintf($handle, chr(0xEF) . chr(0xBB) . chr(0xBF)); // BOM UTF-8
            fputcsv($handle, $headers, ';');
            foreach ($rows as $row) {
                fputcsv($handle, $row, ';');
            }
            fclose($handle);
        };

        return response()->stream($callback, 200, [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '.csv"',
        ]);
    }

    // =========================================================
    // PRIVATE — SERTIFIKAT
    // =========================================================

    private function generateCertificate(Asesmen $asesmen): void
    {
        // Akun simulasi: tidak memakai nomor seri sertifikat resmi.
        if ($asesmen->isDummy()) {
            $asesmen->update(['status' => 'certified']);
            return;
        }

        $certNumber = Certificate::generateCertificateNumber();

        $pdf = Pdf::loadView('certificates.template', [
            'asesmen'            => $asesmen,
            'certificate_number' => $certNumber,
            'issued_date'        => now(),
        ]);

        $path = 'certificates/certificate_' . $asesmen->id . '_' . time() . '.pdf';
        Storage::put('public/' . $path, $pdf->output());

        Certificate::create([
            'asesmen_id'         => $asesmen->id,
            'certificate_number' => $certNumber,
            'issued_date'        => now(),
            'valid_until'        => now()->addYears(3),
            'pdf_path'           => $path,
            'generated_by'       => auth()->id(),
        ]);

        $asesmen->update(['status' => 'certified']);
    }

    public function updateEmail(Request $request, Asesmen $asesmen)
    {
        $asesmen->loadMissing('user');

        $request->validate([
            'email' => [
                'required',
                'email',
                'max:255',
                \Illuminate\Validation\Rule::unique('users', 'email')->ignore($asesmen->user_id),
            ],
        ], [
            'email.unique' => 'Email ini sudah digunakan oleh akun lain.',
        ]);

        $oldEmail = $asesmen->user->email;

        $asesmen->user->update([
            'email'             => $request->email,
            'email_verified_at' => null,
        ]);

        // Invalidate semua session asesi supaya mereka login ulang
        // Ini penting agar verifikasi email berjalan dengan user yang benar
        \Illuminate\Support\Facades\DB::table('sessions')
            ->where('user_id', $asesmen->user_id)
            ->delete();

        // Kirim verifikasi ke email baru
        $asesmen->user->sendEmailVerificationNotification();

        Log::info('[ADMIN] Email asesi diubah', [
            'asesmen_id' => $asesmen->id,
            'old_email'  => $oldEmail,
            'new_email'  => $request->email,
            'by_admin'   => auth()->id(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Email berhasil diubah. Asesi akan diminta login ulang dan verifikasi email baru.',
        ]);
    }


    public function destroyMandiri(Asesmen $asesmen)
    {
        // Guard: hanya boleh hapus mandiri
        if ($asesmen->is_collective) {
            return response()->json(['success' => false, 'message' => 'Asesi kolektif tidak bisa dihapus lewat sini.'], 422);
        }

        // Guard: jangan hapus yang sudah certified atau sedang asesmen
        if (in_array($asesmen->status, ['certified', 'assessed', 'asesmen_started'])) {
            return response()->json(['success' => false, 'message' => 'Asesi dengan status ' . $asesmen->status_label . ' tidak bisa dihapus.'], 422);
        }

        DB::beginTransaction();
        try {
            $nama = $asesmen->full_name ?? $asesmen->user->name;

            // Hapus file storage
            foreach (['photo_path', 'ktp_path', 'document_path', 'pre_assessment_file'] as $col) {
                if ($asesmen->$col) {
                    Storage::disk('public')->delete($asesmen->$col);
                }
            }

            // Hapus user-nya juga (cascade akan hapus asesmen via FK, atau manual)
            $user = $asesmen->user;
            $asesmen->delete();
            if ($user) {
                $user->delete();
            }

            DB::commit();

            Log::info("[ADMIN] Hapus akun mandiri: {$nama} (Asesmen #{$asesmen->id}) oleh Admin #" . auth()->id());

            return response()->json(['success' => true, 'message' => "Akun mandiri {$nama} berhasil dihapus."]);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error destroyMandiri: ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => 'Terjadi kesalahan: ' . $e->getMessage()], 500);
        }
    }


    public function resetPasswordAsesi(Asesmen $asesmen)
    {
        $asesmen->loadMissing('user');

        $defaultPassword = 'password123';

        $asesmen->user->update([
            'password'            => \Illuminate\Support\Facades\Hash::make($defaultPassword),
        ]);

        // Kick active sessions
        DB::table('sessions')
            ->where('user_id', $asesmen->user_id)
            ->delete();

        \App\Services\AuditLogger::log('password.reset_asesi', $asesmen->user, "Reset password asesi {$asesmen->full_name}", ['asesmen_id' => $asesmen->id]);

        Log::info('[ADMIN] Reset password asesi', [
            'asesmen_id' => $asesmen->id,
            'by_admin'   => auth()->id(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Password berhasil direset ke "password123". Asesi akan diminta ganti password saat login berikutnya.',
        ]);
    }

    public function impersonate(Asesmen $asesmen)
    {
        $target = $asesmen->user;

        if (!$target) {
            return back()->with('error', 'User asesi tidak ditemukan.');
        }

        // Simpan admin original di session
        session([
            'impersonate_original_id'   => auth()->id(),
            'impersonate_original_role' => auth()->user()->role,
        ]);

        auth()->login($target);
        \App\Services\AuditLogger::log('impersonate.mulai', $target, "Login sebagai asesi {$target->email}", ['asesmen_id' => $asesmen->id]);

        return redirect()->route('asesi.dashboard')
            ->with('info', 'Sedang impersonate sebagai ' . $target->name);
    }

    public function stopImpersonate()
    {
        $originalId = session('impersonate_original_id');

        if (!$originalId) {
            return redirect()->route('home');
        }

        $admin = \App\Models\User::find($originalId);

        \App\Services\AuditLogger::log('impersonate.selesai', auth()->user(), 'Kembali dari login sebagai ' . auth()->user()?->email);

        session()->forget(['impersonate_original_id', 'impersonate_original_role']);

        if (!$admin) {
            return redirect()->route('login');
        }

        auth()->login($admin);

        return redirect()->route('admin.dashboard')
            ->with('success', 'Kembali ke akun admin.');
    }


    // =========================================================
    // EXPORT BLANKO PENGAJUAN BATCH
    // =========================================================

    /**
     * Export blanko pengajuan BNSP semua peserta batch ke format Excel.
     * - K/BK dari BeritaAcaraAsesi (semua jadwal dalam batch) > frak04 > result
     * - NIK & kode area diformat teks (tidak scientific notation)
     * - Kode Jadwal & Kementerian dikosongkan (isi manual)
     * - Kolom ASAL SEKOLAH/LEMBAGA di paling kanan
     */
    public function exportBatchBlanko(string $batchId)
    {
        $asesmens = Asesmen::with(['user', 'tuk', 'skema', 'schedule', 'frak04'])
            ->where('collective_batch_id', $batchId)
            ->orderBy('full_name')
            ->get();

        abort_if($asesmens->isEmpty(), 404, 'Batch tidak ditemukan.');

        if (!class_exists(\PhpOffice\PhpSpreadsheet\Spreadsheet::class)) {
            abort(500, 'PhpSpreadsheet tidak tersedia. Hubungi administrator.');
        }

        // ── Bangun rekomendasiMap dari SEMUA jadwal dalam batch ──
        // Satu batch bisa punya banyak schedule, tiap schedule punya satu BeritaAcara.
        // Ikuti pola yang sama dengan HasilAsesmenController::showBatch()
        $scheduleIds = Schedule::whereHas(
            'asesmens',
            fn($q) => $q->where('collective_batch_id', $batchId)
        )->pluck('id');

        // asesmen_id => 'K' | 'BK'
        $rekomendasiMap = \App\Models\BeritaAcaraAsesi::whereHas(
            'beritaAcara',
            fn($q) => $q->whereIn('schedule_id', $scheduleIds)
        )->get()->keyBy('asesmen_id')->map(fn($baa) => strtoupper(trim($baa->rekomendasi)));

        // Ambil satu schedule untuk asesor & tanggal uji (schedule pertama per batch)
        $firstSchedule = Schedule::with('asesor')
            ->whereIn('id', $scheduleIds)
            ->orderBy('assessment_date')
            ->first();

        $tglUji      = $firstSchedule?->assessment_date;
        $nomorAsesor = 'MET.' . ($firstSchedule?->asesor?->no_reg_met ?? '');

        // ── Spreadsheet ───────────────────────────────────────
        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet       = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Blanko Pengajuan');

        $headers = [
            'No',
            'NAMA ASESI',
            'NIK',
            'TEMPAT LAHIR',
            'TANGGAL LAHIR (dd/mm/yyyy)',
            'JENIS KELAMIN (L/P)',
            'TEMPAT TINGGAL',
            'KODE KOTA',
            'KODE PROVINSI',
            'TELP',
            'EMAIL',
            'KODE PENDIDIKAN',
            'KODE PEKERJAAN',
            'KODE JADWAL',            // dikosongkan, isi manual
            'TANGGAL UJI (hh/bb/yyyy)',
            'NOMOR REGISTRASI ASESOR',
            'KODE SUMBER ANGGARAN',
            'KODE KEMENTERIAN',        // dikosongkan, isi manual
            'K/BK',
            'ASAL SEKOLAH/LEMBAGA',
            'NAMA SKEMA',
        ];

        $lastCol = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(count($headers));
        $sheet->fromArray($headers, null, 'A1');

        $sheet->getStyle("A1:{$lastCol}1")->applyFromArray([
            'font'      => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'name' => 'Arial', 'size' => 10],
            'fill'      => ['fillType' => 'solid', 'startColor' => ['rgb' => '1F4E79']],
            'alignment' => ['horizontal' => 'center', 'vertical' => 'center', 'wrapText' => true],
            'borders'   => ['allBorders' => ['borderStyle' => 'thin', 'color' => ['rgb' => 'CCCCCC']]],
        ]);
        $sheet->getStyle('T1')->getFill()->setFillType('solid')->getStartColor()->setRGB('2E75B6');
        $sheet->getRowDimension(1)->setRowHeight(32);

        // ── Data Rows ─────────────────────────────────────────
        foreach ($asesmens as $i => $a) {
            $row = $i + 2;

            // K/BK: BeritaAcara (semua jadwal) → frak04 → result asesmen
            if ($rekomendasiMap->has($a->id)) {
                $kbk = $rekomendasiMap->get($a->id); // 'K' atau 'BK'
            } elseif ($a->frak04 && isset($a->frak04->rekomendasi)) {
                $kbk = strtoupper($a->frak04->rekomendasi) === 'K' ? 'K' : 'BK';
            } elseif ($a->result) {
                $kbk = $a->result === 'kompeten' ? 'K' : 'BK';
            } else {
                $kbk = '';
            }

            // Kolom numerik biasa
            $sheet->setCellValue("A{$row}", $i + 1);
            $sheet->setCellValue("B{$row}", strtoupper($a->full_name ?? $a->user->name ?? ''));

            // NIK, Kode Kota, Kode Provinsi → paksa teks
            foreach (
                [
                    "C{$row}" => $a->nik ?? '',
                    "H{$row}" => $a->city_code ?? '',
                    "I{$row}" => $a->province_code ?? '',
                ] as $cell => $val
            ) {
                $sheet->setCellValueExplicit(
                    $cell,
                    $val,
                    \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING
                );
            }

            $sheet->setCellValue("D{$row}", strtoupper($a->birth_place ?? ''));
            $sheet->setCellValue("E{$row}", $a->birth_date ? $a->birth_date->format('d/m/Y') : '');
            $sheet->setCellValue("F{$row}", $a->gender ?? '');
            $sheet->setCellValue("G{$row}", $a->address ?? '');
            $sheet->setCellValue("J{$row}", $a->phone ?? '');
            $sheet->setCellValue("K{$row}", $a->email ?? $a->user->email ?? '');
            $sheet->setCellValue("L{$row}", $a->education ?? '');
            $sheet->setCellValue("M{$row}", $a->occupation ?? '');
            $sheet->setCellValue("N{$row}", '');  // Kode Jadwal — kosong
            $sheet->setCellValue("O{$row}", $tglUji ? $tglUji->format('d/m/Y') : '');
            $sheet->setCellValue("P{$row}", $nomorAsesor);
            $sheet->setCellValue("Q{$row}", $a->budget_source ?? '');
            $sheet->setCellValue("R{$row}", '');  // Kode Kementerian — kosong
            $sheet->setCellValue("S{$row}", $kbk);
            $sheet->setCellValue("T{$row}", $a->institution ?? '');
            $sheet->setCellValue("U{$row}", $a->skema->name ?? '');

            $bgColor = ($i % 2 === 0) ? 'EFF4FB' : 'FFFFFF';
            $sheet->getStyle("A{$row}:S{$row}")->applyFromArray([
                'font'      => ['name' => 'Arial', 'size' => 10],
                'fill'      => ['fillType' => 'solid', 'startColor' => ['rgb' => $bgColor]],
                'alignment' => ['vertical' => 'center'],
                'borders'   => ['allBorders' => ['borderStyle' => 'thin', 'color' => ['rgb' => 'D0D0D0']]],
            ]);
            $sheet->getStyle("T{$row}")->applyFromArray([
                'font'      => ['name' => 'Arial', 'size' => 10],
                'fill'      => ['fillType' => 'solid', 'startColor' => ['rgb' => 'FFFDE7']],
                'alignment' => ['vertical' => 'center'],
                'borders'   => ['allBorders' => ['borderStyle' => 'thin', 'color' => ['rgb' => 'D0D0D0']]],
            ]);
            $sheet->getStyle("U{$row}")->applyFromArray([
                'font'      => ['name' => 'Arial', 'size' => 10],
                'fill'      => ['fillType' => 'solid', 'startColor' => ['rgb' => $bgColor]],
                'alignment' => ['vertical' => 'center'],
                'borders'   => ['allBorders' => ['borderStyle' => 'thin', 'color' => ['rgb' => 'D0D0D0']]],
            ]);
        }

        // ── Post-style ────────────────────────────────────────
        $totalRows = $asesmens->count() + 1;
        $sheet->getStyle("S2:S{$totalRows}")->applyFromArray([
            'font'      => ['bold' => true],
            'alignment' => ['horizontal' => 'center'],
        ]);
        $sheet->getStyle("O2:P{$totalRows}")->applyFromArray(['font' => ['bold' => true]]);
        $sheet->getStyle("A2:A{$totalRows}")->applyFromArray(['alignment' => ['horizontal' => 'center']]);
        $sheet->getStyle("F2:F{$totalRows}")->applyFromArray(['alignment' => ['horizontal' => 'center']]);

        // ── Lebar kolom ───────────────────────────────────────
        foreach (
            [
                'A' => 5,
                'B' => 32,
                'C' => 22,
                'D' => 18,
                'E' => 16,
                'F' => 8,
                'G' => 42,
                'H' => 12,
                'I' => 12,
                'J' => 16,
                'K' => 28,
                'L' => 14,
                'M' => 14,
                'N' => 16,
                'O' => 18,
                'P' => 26,
                'Q' => 18,
                'R' => 16,
                'S' => 8,
                'T' => 35,
                'U' => 40,
            ] as $col => $width
        ) {
            $sheet->getColumnDimension($col)->setWidth($width);
        }

        $sheet->freezePane('A2');

        $writer   = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
        $filename = 'blanko_pengajuan_' . $batchId . '_' . date('Ymd') . '.xlsx';
        $tmpPath  = storage_path('app/tmp_blanko_' . $filename);
        $writer->save($tmpPath);

        return response()->download($tmpPath, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

        // =========================================================
    // EXPORT BLANKO PENGAJUAN — MANDIRI PER TUK
    // =========================================================

    /**
     * Export blanko pengajuan BNSP untuk semua asesi MANDIRI di satu TUK.
     * Beda dengan batch kolektif: tiap asesi mandiri bisa punya jadwal & asesor
     * yang berbeda-beda, jadi kolom TANGGAL UJI & NOMOR REGISTRASI ASESOR
     * diambil per-baris (bukan satu nilai untuk semua peserta).
     */
    public function exportMandiriPerTukBlanko(Request $request, int $tukId)
    {
        $tuk = Tuk::findOrFail($tukId);

        $query = Asesmen::with(['user', 'tuk', 'assignedTuk', 'skema', 'frak04', 'schedule.asesor', 'schedule.beritaAcara.asesis'])
            ->where('is_collective', false)
            ->where(function ($q) use ($tukId) {
                $q->where('assigned_tuk_id', $tukId)
                    ->orWhere(function ($q2) use ($tukId) {
                        $q2->where('tuk_id', $tukId)->whereNull('assigned_tuk_id');
                    });
            });

        // ← BARU: filter berdasarkan checkbox yang dipilih admin
        $selectedIds = array_filter((array) $request->input('ids', []));
        if (!empty($selectedIds)) {
            $query->whereIn('id', $selectedIds);
        }

        $asesmens = $query->orderBy('full_name')->get();

        abort_if($asesmens->isEmpty(), 404, empty($selectedIds)
            ? 'Tidak ada asesi mandiri untuk TUK ini.'
            : 'Tidak ada asesi yang dipilih ditemukan untuk TUK ini.');

        if (!class_exists(\PhpOffice\PhpSpreadsheet\Spreadsheet::class)) {
            abort(500, 'PhpSpreadsheet tidak tersedia. Hubungi administrator.');
        }

        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet       = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Blanko Pengajuan Mandiri');

        $headers = [
            'No',
            'NAMA ASESI',
            'NIK',
            'TEMPAT LAHIR',
            'TANGGAL LAHIR (dd/mm/yyyy)',
            'JENIS KELAMIN (L/P)',
            'TEMPAT TINGGAL',
            'KODE KOTA',
            'KODE PROVINSI',
            'TELP',
            'EMAIL',
            'KODE PENDIDIKAN',
            'KODE PEKERJAAN',
            'KODE JADWAL',
            'TANGGAL UJI (hh/bb/yyyy)',
            'NOMOR REGISTRASI ASESOR',
            'KODE SUMBER ANGGARAN',
            'KODE KEMENTERIAN',
            'K/BK',
            'ASAL SEKOLAH/LEMBAGA',
            'NAMA SKEMA',
        ];

        $lastCol = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(count($headers));
        $sheet->fromArray($headers, null, 'A1');

        $sheet->getStyle("A1:{$lastCol}1")->applyFromArray([
            'font'      => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'name' => 'Arial', 'size' => 10],
            'fill'      => ['fillType' => 'solid', 'startColor' => ['rgb' => '1F4E79']],
            'alignment' => ['horizontal' => 'center', 'vertical' => 'center', 'wrapText' => true],
            'borders'   => ['allBorders' => ['borderStyle' => 'thin', 'color' => ['rgb' => 'CCCCCC']]],
        ]);
        $sheet->getStyle('T1')->getFill()->setFillType('solid')->getStartColor()->setRGB('2E75B6');
        $sheet->getRowDimension(1)->setRowHeight(32);

        foreach ($asesmens as $i => $a) {
            $row = $i + 2;

            // K/BK: BeritaAcara jadwal asesi ini → frak04 → result
            $rek = $a->schedule?->beritaAcara?->asesis
                ->where('asesmen_id', $a->id)->first()?->rekomendasi;

            if ($rek) {
                $kbk = strtoupper(trim($rek));
            } elseif ($a->frak04 && isset($a->frak04->rekomendasi)) {
                $kbk = strtoupper($a->frak04->rekomendasi) === 'K' ? 'K' : 'BK';
            } elseif ($a->result) {
                $kbk = $a->result === 'kompeten' ? 'K' : 'BK';
            } else {
                $kbk = '';
            }

            $nomorAsesor = $a->schedule?->asesor?->no_reg_met
                ? 'MET.' . $a->schedule->asesor->no_reg_met
                : '';

            $sheet->setCellValue("A{$row}", $i + 1);
            $sheet->setCellValue("B{$row}", strtoupper($a->full_name ?? $a->user->name ?? ''));

            foreach (
                [
                    "C{$row}" => $a->nik ?? '',
                    "H{$row}" => $a->city_code ?? '',
                    "I{$row}" => $a->province_code ?? '',
                ] as $cell => $val
            ) {
                $sheet->setCellValueExplicit(
                    $cell,
                    $val,
                    \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING
                );
            }

            $sheet->setCellValue("D{$row}", strtoupper($a->birth_place ?? ''));
            $sheet->setCellValue("E{$row}", $a->birth_date ? $a->birth_date->format('d/m/Y') : '');
            $sheet->setCellValue("F{$row}", $a->gender ?? '');
            $sheet->setCellValue("G{$row}", $a->address ?? '');
            $sheet->setCellValue("J{$row}", $a->phone ?? '');
            $sheet->setCellValue("K{$row}", $a->email ?? $a->user->email ?? '');
            $sheet->setCellValue("L{$row}", $a->education ?? '');
            $sheet->setCellValue("M{$row}", $a->occupation ?? '');
            $sheet->setCellValue("N{$row}", ''); // Kode Jadwal — kosong
            $sheet->setCellValue("O{$row}", $a->schedule?->assessment_date ? $a->schedule->assessment_date->format('d/m/Y') : '');
            $sheet->setCellValue("P{$row}", $nomorAsesor);
            $sheet->setCellValue("Q{$row}", $a->budget_source ?? '');
            $sheet->setCellValue("R{$row}", ''); // Kode Kementerian — kosong
            $sheet->setCellValue("S{$row}", $kbk);
            $sheet->setCellValue("T{$row}", $a->institution ?? '');
            $sheet->setCellValue("U{$row}", $a->skema->name ?? '');

            $bgColor = ($i % 2 === 0) ? 'EFF4FB' : 'FFFFFF';
            $sheet->getStyle("A{$row}:S{$row}")->applyFromArray([
                'font'      => ['name' => 'Arial', 'size' => 10],
                'fill'      => ['fillType' => 'solid', 'startColor' => ['rgb' => $bgColor]],
                'alignment' => ['vertical' => 'center'],
                'borders'   => ['allBorders' => ['borderStyle' => 'thin', 'color' => ['rgb' => 'D0D0D0']]],
            ]);
            $sheet->getStyle("T{$row}")->applyFromArray([
                'font'      => ['name' => 'Arial', 'size' => 10],
                'fill'      => ['fillType' => 'solid', 'startColor' => ['rgb' => 'FFFDE7']],
                'alignment' => ['vertical' => 'center'],
                'borders'   => ['allBorders' => ['borderStyle' => 'thin', 'color' => ['rgb' => 'D0D0D0']]],
            ]);
            $sheet->getStyle("U{$row}")->applyFromArray([
                'font'      => ['name' => 'Arial', 'size' => 10],
                'fill'      => ['fillType' => 'solid', 'startColor' => ['rgb' => $bgColor]],
                'alignment' => ['vertical' => 'center'],
                'borders'   => ['allBorders' => ['borderStyle' => 'thin', 'color' => ['rgb' => 'D0D0D0']]],
            ]);
        }

        $totalRows = $asesmens->count() + 1;
        $sheet->getStyle("S2:S{$totalRows}")->applyFromArray([
            'font'      => ['bold' => true],
            'alignment' => ['horizontal' => 'center'],
        ]);
        $sheet->getStyle("O2:P{$totalRows}")->applyFromArray(['font' => ['bold' => true]]);
        $sheet->getStyle("A2:A{$totalRows}")->applyFromArray(['alignment' => ['horizontal' => 'center']]);
        $sheet->getStyle("F2:F{$totalRows}")->applyFromArray(['alignment' => ['horizontal' => 'center']]);

        foreach (
            [
                'A' => 5, 'B' => 32, 'C' => 22, 'D' => 18, 'E' => 16, 'F' => 8,
                'G' => 42, 'H' => 12, 'I' => 12, 'J' => 16, 'K' => 28, 'L' => 14,
                'M' => 14, 'N' => 16, 'O' => 18, 'P' => 26, 'Q' => 18, 'R' => 16,
                'S' => 8, 'T' => 35, 'U' => 40,
            ] as $col => $width
        ) {
            $sheet->getColumnDimension($col)->setWidth($width);
        }

        $sheet->freezePane('A2');

        $writer   = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
        $filename = 'blanko_pengajuan_mandiri_' . \Illuminate\Support\Str::slug($tuk->code ?: $tuk->name) . '_' . date('Ymd') . '.xlsx';
        $tmpPath  = storage_path('app/tmp_blanko_mandiri_' . $filename);
        $writer->save($tmpPath);

        return response()->download($tmpPath, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    /**
 * Detail batch + asesi mandiri untuk satu TUK — dipanggil via AJAX untuk mengisi modal.
 */
public function tukBatches(Tuk $tuk)
{
    $asesmens = Asesmen::with(['skema'])
        ->where(function ($q) use ($tuk) {
            $q->where('tuk_id', $tuk->id)
                ->orWhere('assigned_tuk_id', $tuk->id);
        })
        ->get();

    $batches = $asesmens
        ->where('is_collective', true)
        ->whereNotNull('collective_batch_id')
        ->groupBy('collective_batch_id')
        ->map(function ($members) {
            $first = $members->first();
            $allComplete = $members->every(fn($m) => $m->status === 'data_completed');
            $anyStarted = $members->contains(
                fn($m) => !in_array($m->status, ['registered', 'data_completed'])
            );

            return [
                'batch_id'         => $first->collective_batch_id,
                'skema'            => $first->skema->name ?? '-',
                'total'            => $members->count(),
                'registration_date'=> $first->registration_date?->translatedFormat('d M Y'),
                'label'            => $anyStarted ? 'Berjalan' : ($allComplete ? 'Siap Mulai' : 'Dalam Proses'),
                'badge'            => $anyStarted ? 'success' : ($allComplete ? 'warning' : 'secondary'),
                'url'              => route('admin.asesi.batch.show', $first->collective_batch_id),
            ];
        })
        ->sortByDesc('registration_date')
        ->values();

    $mandiri = $asesmens->where('is_collective', false)->values();

    return response()->json([
        'success' => true,
        'tuk'     => [
            'name' => $tuk->name,
            'code' => $tuk->code,
        ],
        'batches' => $batches,
        'mandiri_count' => $mandiri->count(),
        'mandiri_url'   => $mandiri->isNotEmpty() ? route('admin.asesi.mandiri-per-tuk', $tuk->id) : null,
    ]);
}


/**
 * Data untuk search global di tab Per TUK.
 * Batch  → 1 item per collective_batch_id
 * Mandiri → 1 item per (TUK efektif + asal lembaga), link ke halaman mandiri-per-tuk
 */
private function buildTukSearchIndex($asesmens)
{
    $fmtDates = fn($group) => $group->pluck('schedule.assessment_date')
        ->filter()
        ->unique(fn($d) => $d->format('Y-m-d'))
        ->sort()
        ->map(fn($d) => $d->translatedFormat('d M Y'))
        ->values()
        ->all();

    $batches = $asesmens
        ->filter(fn($a) => $a->is_collective && $a->collective_batch_id)
        ->groupBy('collective_batch_id')
        ->map(function ($members, $batchId) use ($fmtDates) {
            $first = $members->first();
            return [
                'type'         => 'batch',
                'title'        => $batchId,
                'institutions' => $members->pluck('institution')->filter()->unique()->values()->all(),
                'tuk'          => $first->tuk->name ?? '-',
                'skema'        => $first->skema->name ?? '-',
                'total'        => $members->count(),
                'dates'        => $fmtDates($members),
                'url'          => route('admin.asesi.batch.show', $batchId),
            ];
        })
        ->values();

    $mandiri = $asesmens
        ->filter(fn($a) => !$a->is_collective && $a->getEffectiveTuk())
        ->groupBy(fn($a) => $a->getEffectiveTuk()->id . '|' . mb_strtolower(trim($a->institution ?? '')))
        ->map(function ($members) use ($fmtDates) {
            $first = $members->first();
            $tuk   = $first->getEffectiveTuk();
            return [
                'type'         => 'mandiri',
                'title'        => $first->institution ?: 'Tanpa asal lembaga',
                'institutions' => array_values(array_filter([$first->institution])),
                'tuk'          => $tuk->name,
                'skema'        => $members->pluck('skema.name')->filter()->unique()->implode(', ') ?: '-',
                'total'        => $members->count(),
                'dates'        => $fmtDates($members),
                'url'          => route('admin.asesi.mandiri-per-tuk', $tuk->id),
            ];
        })
        ->values();

    return $batches->concat($mandiri)->values();
}
}
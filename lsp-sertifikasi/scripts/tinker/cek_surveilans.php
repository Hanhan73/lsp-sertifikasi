<?php

/**
 * Cek fitur Surveilans Pemegang Sertifikat — AMAN untuk production:
 * semua simulasi submit dijalankan di dalam transaksi lalu di-ROLLBACK.
 *
 * Jalankan:
 *   php artisan tinker --execute="require base_path('scripts/tinker/cek_surveilans.php');"
 *
 * Opsional: set batch yang dicek lewat env, mis.
 *   SURV_BATCH=PT-JISS-...  php artisan tinker --execute="require base_path('scripts/tinker/cek_surveilans.php');"
 */

use App\Models\Asesmen;
use App\Services\SurveilansService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

$svc  = app(SurveilansService::class);
$line = fn($t = '') => print($t . PHP_EOL);
$ok   = fn($cond, $msg) => print(($cond ? '  [OK]   ' : '  [GAGAL] ') . $msg . PHP_EOL);

$line('=== 1. Sebaran status surveilans (semua asesi) ===');
$all = Asesmen::with(['beritaAcaraAsesi', 'surveilans'])->get();
$by  = $all->groupBy(fn($a) => $a->statusSurveilans())->map->count();
$line('  open (boleh isi)  : ' . ($by['open'] ?? 0));
$line('  locked (terkunci) : ' . ($by['locked'] ?? 0));
$line('  hidden (BK)       : ' . ($by['hidden'] ?? 0));
$line('  sudah mengisi     : ' . $all->filter(fn($a) => $a->surveilans?->isSubmitted())->count());

$line();
$line('=== 2. Contoh per kondisi ===');
foreach (['open', 'locked', 'hidden'] as $st) {
    $a = $all->first(fn($x) => $x->statusSurveilans() === $st);
    $line("  {$st}: " . ($a ? "#{$a->id} {$a->full_name} (status={$a->status}, hasil=" . ($a->hasilUjikom() ?? '-') . ')' : '(tidak ada)'));
}

$line();
$line('=== 3. Simulasi submit + validasi bersyarat (di-rollback) ===');
$target = $all->first(fn($x) => $x->canFillSurveilans());
if (!$target) {
    $line('  Tidak ada asesi berstatus certified/certificate_distributed — simulasi dilewati.');
} else {
    $payload = [
        'tahun_sertifikat' => '2026', 'instansi' => 'Uji', 'jabatan' => 'Uji', 'kontak' => '080000000000',
        'no_sertifikat' => 'UJI-001', 'nama' => 'x', 'skema' => 'x', 'tanggal_ujikom' => '2026-01-01',
        'status_pekerjaan' => 'Wirausaha', 'kesesuaian_pekerjaan' => 'Sesuai',
        'perubahan_jabatan' => 'Tidak ada perubahan', 'penerapan' => [4, 4, 4, 4, 4, 4, 4, 4],
        'relevansi' => 'Relevan', 'pelatihan_setelah' => 'Tidak', 'perkembangan_teknologi' => 'Ya',
        'kompetensi_ditingkatkan' => ['Komunikasi bisnis'], 'manfaat' => [5, 5, 5, 5, 5],
        'manfaat_nyata' => 'Uji', 'ada_kendala' => 'Ya', 'kendala' => '',
        'butuh_pelatihan_lanjutan' => 'Ya', 'pernyataan' => '1',
    ];

    DB::beginTransaction();
    try {
        try {
            $svc->save($target, $payload);
            $ok(false, 'ada_kendala=Ya tanpa penjelasan seharusnya DITOLAK');
        } catch (ValidationException $e) {
            $ok(isset($e->errors()['kendala']), 'ada_kendala=Ya tanpa penjelasan ditolak (kendala wajib)');
        }

        $r = $svc->save($target, array_merge($payload, ['ada_kendala' => 'Tidak']));
        $ok($r->exists, 'ada_kendala=Tidak tanpa penjelasan diterima');
        $ok($r->rata_penerapan == 4.0 && $r->rata_manfaat == 5.0, "rata-rata tersimpan ({$r->rata_penerapan} / {$r->rata_manfaat})");
        $ok($target->fresh()->status === $target->status, 'status asesmen tidak berubah');
    } finally {
        DB::rollBack();
        $line('  (semua perubahan simulasi di-rollback)');
    }
}

$line();
$line('=== 4. Hitungan progress admin per batch (penyebut = asesi Kompeten) ===');
$batchFilter = env('SURV_BATCH');
$batches = Asesmen::with(['beritaAcaraAsesi', 'surveilans'])
    ->whereNotNull('collective_batch_id')
    ->when($batchFilter, fn($q) => $q->where('collective_batch_id', $batchFilter))
    ->get()
    ->groupBy('collective_batch_id');

foreach ($batches->take($batchFilter ? 1 : 15) as $id => $members) {
    $p = $svc->progress($members);
    $line(sprintf('  %-60s peserta=%3d  surveilans=%d/%d', $id, $members->count(), $p['done'], $p['total']));
}
if (!$batchFilter && $batches->count() > 15) {
    $line('  ... (' . ($batches->count() - 15) . ' batch lain; pakai SURV_BATCH=<id> untuk satu batch)');
}

$line();
$line('Selesai.');

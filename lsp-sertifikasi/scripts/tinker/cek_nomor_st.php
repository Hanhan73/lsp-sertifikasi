<?php

/**
 * Cek nomor surat tugas (schedules.sk_number) yang dipakai lebih dari satu jadwal.
 * Bisa terjadi sebelum perbaikan generateSkNumber bila jadwal yang sudah disetujui dihapus.
 * Hanya membaca, tidak mengubah apa pun.
 *
 * Jalankan di server:
 *   php artisan tinker --execute="require base_path('scripts/tinker/cek_nomor_st.php');"
 */

use App\Models\Schedule;

$dobel = Schedule::query()
    ->whereNotNull('sk_number')
    ->select('sk_number')
    ->groupBy('sk_number')
    ->havingRaw('COUNT(*) > 1')
    ->pluck('sk_number');

if ($dobel->isEmpty()) {
    echo '  Tidak ada nomor surat tugas dobel.' . PHP_EOL;
    return;
}

echo "  Ditemukan {$dobel->count()} nomor surat tugas yang dipakai lebih dari satu jadwal:" . PHP_EOL;
foreach ($dobel as $nomor) {
    echo PHP_EOL . "  {$nomor}" . PHP_EOL;
    Schedule::with('tuk')->where('sk_number', $nomor)->orderBy('approved_at')->get()
        ->each(function ($s) {
            echo sprintf(
                "    - jadwal #%d · ujian %s · disetujui %s · %s · %s" . PHP_EOL,
                $s->id,
                $s->assessment_date?->format('d/m/Y') ?? '-',
                $s->approved_at?->format('d/m/Y H:i') ?? '-',
                $s->tuk?->name ?? '-',
                $s->approval_status,
            );
        });
}

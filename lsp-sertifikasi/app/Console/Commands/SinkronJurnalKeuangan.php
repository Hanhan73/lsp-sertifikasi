<?php

namespace App\Console\Commands;

use App\Models\ChartOfAccount;
use App\Models\User;
use App\Services\CekJurnalService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Buat jurnal yang hilang untuk SEMUA transaksi keuangan di sistem, memakai TANGGAL TRANSAKSI ASLI
 * (bukan tanggal hari ini), supaya laporan per bulan/tahun benar.
 *
 *   php artisan keuangan:sinkron-jurnal                        → hanya menampilkan (tidak mengubah apa pun)
 *   php artisan keuangan:sinkron-jurnal --perbaiki             → buat jurnal yang hilang
 *   php artisan keuangan:sinkron-jurnal --perbaiki --jenis=honor
 *       (jenis: honor, pembayaran, kolektif, piutang, pendapatan, biaya-ops)
 *
 * Yang diperiksa (jurnal yang sudah ada TIDAK diubah):
 *   Honor dibuat       Dr 5-001 / Cr 2-001        tanggal kwitansi
 *   Honor dibayar      Dr 2-001 / Cr 1-002        tanggal dibayar
 *   Piutang asesi      Dr 1-003 / Cr 4-001        tanggal pembayaran dibuat
 *   Pelunasan asesi    Dr 1-002 / Cr 1-003        tanggal diverifikasi
 *   Piutang invoice    Dr 1-003 / Cr 4-001        tanggal invoice
 *   Angsuran invoice   Dr 1-002 / Cr 1-003        tanggal diverifikasi
 *   Piutang lainnya    Dr akun piutang / Cr lawan tanggal piutang
 *   Pelunasan piutang  Dr 1-002 / Cr akun piutang tanggal lunas
 *   Pendapatan luar    Dr 1-002 / Cr akun pendapatan  tanggal
 *   Biaya operasional  Dr 5-002 / Cr 1-002        tanggal
 * Biaya operasional yang jurnalnya ADA tapi nominalnya beda: keuangan:sinkron-biaya-ops.
 */
class SinkronJurnalKeuangan extends Command
{
    protected $signature = 'keuangan:sinkron-jurnal
                            {--perbaiki : Buat jurnal yang hilang}
                            {--jenis= : honor, pembayaran, kolektif, piutang, pendapatan, atau biaya-ops (default: semua)}';

    protected $description = 'Cek & buat jurnal yang hilang untuk semua transaksi keuangan (tanggal transaksi asli)';

    private const AKUN = ['1-002', '1-003', '2-001', '4-001', '5-001', '5-002'];

    public function handle(CekJurnalService $cek): int
    {
        $jenis = $this->option('jenis');
        if ($jenis && !array_key_exists($jenis, CekJurnalService::GRUP)) {
            $this->error('--jenis harus salah satu dari: ' . implode(', ', array_keys(CekJurnalService::GRUP)) . '.');
            return self::FAILURE;
        }

        $kurang = collect(self::AKUN)->reject(fn ($k) => ChartOfAccount::where('kode', $k)->exists());
        if ($kurang->isNotEmpty()) {
            $this->error('Akun belum ada di Chart of Account: ' . $kurang->implode(', '));
            $this->line('Jalankan dulu: php artisan db:seed --class=ChartOfAccountSeeder  (aman, insertOrIgnore)');
            return self::FAILURE;
        }

        $tugas = $cek->daftar($jenis);
        $salah = $cek->tidakCocok($jenis);

        if ($tugas->isEmpty() && $salah->isEmpty()) {
            $this->info('Tidak ada jurnal yang hilang.');
            $this->info('Tidak ada jurnal yang tidak cocok.');
            return self::SUCCESS;
        }

        $bisa = $tugas->filter(fn ($t) => $t['jalankan'] !== null);

        if ($tugas->isNotEmpty()) {
            $this->line('<options=bold>JURNAL HILANG</>');
            $this->table(
                ['Jenis', 'ID', 'Nomor / Nama', 'Tanggal Jurnal', 'Nominal', 'Catatan'],
                $tugas->map(fn ($t) => [
                    $t['jenis'], $t['id'], mb_strimwidth((string) $t['label'], 0, 45, '…'),
                    $t['tanggal'] ? Carbon::parse($t['tanggal'])->format('d/m/Y') : '-',
                    $this->rp($t['nominal']),
                    $t['catatan'],
                ])
            );
            $tugas->groupBy('jenis')->each(fn ($g, $nama) => $this->line(sprintf(
                '%-19s %3d jurnal hilang, total %s', $nama . ':', $g->count(), $this->rp($g->sum('nominal'))
            )));
            if ($bisa->count() < $tugas->count()) {
                $this->warn(($tugas->count() - $bisa->count()) . ' baris dilewati (lihat kolom Catatan).');
            }
        } else {
            $this->info('Tidak ada jurnal yang hilang.');
        }

        if ($salah->isNotEmpty()) {
            $this->newLine();
            $this->line('<options=bold>JURNAL TIDAK COCOK DENGAN SUMBERNYA</>');
            $this->table(
                ['Jenis', 'Jurnal', 'Tanggal', 'Nominal Jurnal', 'Nominal Sumber', 'Masalah', 'Tindakan'],
                $salah->map(fn ($s) => [
                    $s['jenis'], $s['nomor'],
                    $s['tanggal'] ? Carbon::parse($s['tanggal'])->format('d/m/Y') : '-',
                    $this->rp($s['nominal_jurnal']),
                    $s['nominal_sumber'] === null ? '-' : $this->rp($s['nominal_sumber']),
                    $s['masalah'], $s['tindakan'],
                ])
            );
        }

        if (!$this->option('perbaiki')) {
            $this->newLine();
            $this->comment('Belum ada yang diubah. Jalankan dengan --perbaiki untuk memperbaiki jurnal di atas.');
            return self::SUCCESS;
        }

        $jalan = collect();
        if ($bisa->isNotEmpty() && $this->confirm("Buat {$bisa->count()} jurnal yang hilang?", true)) {
            $jalan = $jalan->merge($bisa->map(fn ($t) => [
                'judul' => "{$t['jenis']} #{$t['id']} {$t['label']}", 'user_id' => $t['user_id'], 'aksi' => $t['jalankan'],
            ]));
        }
        $manual = $salah->filter(fn ($s) => $s['perbaiki'] === null);
        if ($manual->isNotEmpty()) {
            $this->warn("{$manual->count()} jurnal bertanda PERIKSA MANUAL tidak diubah: pembayaran asesinya sudah terhapus, "
                . 'tapi uangnya mungkin benar diterima. Cek mutasi bank dulu.');
        }
        $salah = $salah->reject(fn ($s) => $s['perbaiki'] === null);
        if ($salah->isNotEmpty() && $this->confirm("Perbaiki {$salah->count()} jurnal yang tidak cocok?", true)) {
            $jalan = $jalan->merge($salah->map(fn ($s) => [
                'judul' => "{$s['jenis']} {$s['nomor']} ({$s['tindakan']})", 'user_id' => $s['user_id'], 'aksi' => $s['perbaiki'],
            ]));
        }

        if ($jalan->isEmpty()) {
            $this->line('Tidak ada yang dibuat.');
            return self::SUCCESS;
        }

        $cadangan = User::whereIn('role', ['bendahara', 'admin'])->orderBy('id')->first();
        $berhasil = 0;
        $gagal    = 0;

        foreach ($jalan as $t) {
            try {
                $user = ($t['user_id'] ? User::find($t['user_id']) : null) ?? $cadangan;
                if (!$user) {
                    throw new \RuntimeException('Tidak ada user bendahara/admin untuk dicatat sebagai pembuat jurnal.');
                }
                Auth::setUser($user); // journal_entries.created_by wajib diisi

                DB::transaction($t['aksi']);
                $this->info("  ✔ {$t['judul']}");
                $berhasil++;
            } catch (\Throwable $e) {
                $this->error("  ✘ {$t['judul']} — GAGAL: {$e->getMessage()}");
                $gagal++;
            }
        }

        $this->newLine();
        $this->info("Selesai. Berhasil: {$berhasil} | Gagal: {$gagal}");

        return $gagal > 0 ? self::FAILURE : self::SUCCESS;
    }

    private function rp(float $n): string
    {
        return 'Rp ' . number_format($n, 0, ',', '.');
    }
}

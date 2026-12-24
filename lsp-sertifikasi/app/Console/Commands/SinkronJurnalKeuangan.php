<?php

namespace App\Console\Commands;

use App\Models\ChartOfAccount;
use App\Models\HonorPayment;
use App\Models\JournalEntry;
use App\Models\Payment;
use App\Models\User;
use App\Services\JournalService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Buat jurnal yang hilang untuk kwitansi honor & pembayaran asesi, memakai TANGGAL TRANSAKSI ASLI
 * (bukan tanggal hari ini), supaya laporan per bulan/tahun benar.
 *
 *   php artisan keuangan:sinkron-jurnal                      → hanya menampilkan (tidak mengubah apa pun)
 *   php artisan keuangan:sinkron-jurnal --perbaiki           → buat jurnal yang hilang
 *   php artisan keuangan:sinkron-jurnal --perbaiki --jenis=honor   (atau --jenis=pembayaran)
 *
 * Yang diperiksa (jurnal yang sudah ada TIDAK diubah):
 *   Honor dibuat   : semua kwitansi                → Dr 5-001 / Cr 2-001, tanggal kwitansi
 *   Honor dibayar  : status sudah_dibayar/dikonfirmasi → Dr 2-001 / Cr 1-002, tanggal dibayar
 *   Piutang asesi  : pembayaran verified           → Dr 1-003 / Cr 4-001, tanggal pembayaran dibuat
 *   Pelunasan asesi: pembayaran verified           → Dr 1-002 / Cr 1-003, tanggal diverifikasi
 * Biaya operasional punya perintah sendiri: keuangan:sinkron-biaya-ops.
 */
class SinkronJurnalKeuangan extends Command
{
    protected $signature = 'keuangan:sinkron-jurnal
                            {--perbaiki : Buat jurnal yang hilang}
                            {--jenis= : honor atau pembayaran (default: keduanya)}';

    protected $description = 'Cek & buat jurnal yang hilang untuk kwitansi honor dan pembayaran asesi (tanggal transaksi asli)';

    private const AKUN = ['1-002', '1-003', '2-001', '4-001', '5-001'];

    public function handle(JournalService $jurnal): int
    {
        $jenis = $this->option('jenis');
        if ($jenis && !in_array($jenis, ['honor', 'pembayaran'], true)) {
            $this->error('--jenis harus honor atau pembayaran.');
            return self::FAILURE;
        }

        $kurang = collect(self::AKUN)->reject(fn ($k) => ChartOfAccount::where('kode', $k)->exists());
        if ($kurang->isNotEmpty()) {
            $this->error('Akun belum ada di Chart of Account: ' . $kurang->implode(', '));
            $this->line('Jalankan dulu: php artisan db:seed --class=ChartOfAccountSeeder  (aman, insertOrIgnore)');
            return self::FAILURE;
        }

        $tugas = collect();
        if (!$jenis || $jenis === 'honor') {
            $tugas = $tugas->merge($this->tugasHonor($jurnal));
        }
        if (!$jenis || $jenis === 'pembayaran') {
            $tugas = $tugas->merge($this->tugasPembayaran($jurnal));
        }

        if ($tugas->isEmpty()) {
            $this->info('Tidak ada jurnal yang hilang.');
            return self::SUCCESS;
        }

        $this->table(
            ['Jenis', 'ID', 'Nomor / Nama', 'Tanggal Jurnal', 'Nominal', 'Catatan'],
            $tugas->map(fn ($t) => [
                $t['jenis'], $t['id'], $t['label'],
                $t['tanggal'] ? Carbon::parse($t['tanggal'])->format('d/m/Y') : '-',
                'Rp ' . number_format($t['nominal'], 0, ',', '.'),
                $t['catatan'],
            ])
        );

        $bisa = $tugas->filter(fn ($t) => $t['jalankan'] !== null);
        $tugas->groupBy('jenis')->each(fn ($g, $nama) => $this->line(sprintf(
            '%-16s %3d jurnal hilang, total Rp %s', $nama . ':', $g->count(),
            number_format($g->sum('nominal'), 0, ',', '.')
        )));
        if ($bisa->count() < $tugas->count()) {
            $this->warn(($tugas->count() - $bisa->count()) . ' baris dilewati (lihat kolom Catatan).');
        }

        if (!$this->option('perbaiki')) {
            $this->newLine();
            $this->comment('Belum ada yang diubah. Jalankan dengan --perbaiki untuk membuat jurnal di atas.');
            return self::SUCCESS;
        }

        if ($bisa->isEmpty() || !$this->confirm("Buat {$bisa->count()} jurnal yang hilang?", true)) {
            $this->line('Tidak ada yang dibuat.');
            return self::SUCCESS;
        }

        $cadangan = User::whereIn('role', ['bendahara', 'admin'])->orderBy('id')->first();
        $berhasil = 0;
        $gagal    = 0;

        foreach ($bisa as $t) {
            try {
                $user = ($t['user_id'] ? User::find($t['user_id']) : null) ?? $cadangan;
                if (!$user) {
                    throw new \RuntimeException('Tidak ada user bendahara/admin untuk dicatat sebagai pembuat jurnal.');
                }
                Auth::setUser($user); // journal_entries.created_by wajib diisi

                DB::transaction($t['jalankan']);
                $this->info("  ✔ {$t['jenis']} #{$t['id']} {$t['label']}");
                $berhasil++;
            } catch (\Throwable $e) {
                $this->error("  ✘ {$t['jenis']} #{$t['id']} {$t['label']} — GAGAL: {$e->getMessage()}");
                $gagal++;
            }
        }

        $this->newLine();
        $this->info("Selesai. Berhasil: {$berhasil} | Gagal: {$gagal}");

        return $gagal > 0 ? self::FAILURE : self::SUCCESS;
    }

    private function ada(string $refType, int $id): bool
    {
        return JournalEntry::existsFor($refType, $id);
    }

    private function tanggal($nilai): ?string
    {
        return $nilai ? Carbon::parse($nilai)->toDateString() : null;
    }

    private function tugasHonor(JournalService $jurnal): array
    {
        $tugas = [];

        // Urut per kwitansi: jurnal "dibuat" (utang) selalu lebih dulu daripada "dibayar" (pelunasan)
        foreach (HonorPayment::with(['asesor', 'details'])->orderBy('id')->get() as $h) {
            if (!$this->ada(HonorPayment::class . '_dibuat', $h->id)) {
                $tgl = $this->tanggal($h->tanggal_kwitansi ?? $h->created_at);
                $tugas[] = [
                    'jenis'    => 'Honor dibuat',
                    'id'       => $h->id,
                    'label'    => $h->nomor_kwitansi,
                    'tanggal'  => $tgl,
                    'nominal'  => (float) $h->total,
                    'catatan'  => '',
                    'user_id'  => $h->dibuat_oleh,
                    'jalankan' => fn () => $jurnal->jurnalHonorDibuat($h->fresh(['asesor']), $tgl),
                ];
            }

            $sudahBayar = in_array($h->status, ['sudah_dibayar', 'dikonfirmasi'], true);
            if ($sudahBayar && !$this->ada(HonorPayment::class, $h->id)) {
                $tugas[] = [
                    'jenis'    => 'Honor dibayar',
                    'id'       => $h->id,
                    'label'    => $h->nomor_kwitansi,
                    'tanggal'  => $this->tanggal($h->dibayar_at),
                    'nominal'  => (float) $h->total,
                    'catatan'  => $h->dibayar_at ? '' : 'DILEWATI: tanggal dibayar kosong',
                    'user_id'  => $h->dibayar_oleh ?? $h->dibuat_oleh,
                    // jurnalHonorDibayar memakai dibayar_at
                    'jalankan' => $h->dibayar_at ? fn () => $jurnal->jurnalHonorDibayar($h->fresh(['asesor'])) : null,
                ];
            }
        }

        return $tugas;
    }

    private function tugasPembayaran(JournalService $jurnal): array
    {
        $tugas = [];

        // Akun simulasi (dummy) tidak masuk keuangan
        $payments = Payment::with(['asesmen.skema'])
            ->where('status', 'verified')
            ->whereHas('asesmen', fn ($q) => $q->bukanDummy())
            ->orderBy('id')->get();

        foreach ($payments as $p) {
            $nama = $p->asesmen->full_name ?? '-';

            if (!$this->ada(Payment::class . '_piutang', $p->id)) {
                // Piutang tidak boleh lebih lambat dari pelunasannya
                $tgl = $this->tanggal(collect([$p->created_at, $p->verified_at])->filter()->min());
                $tugas[] = [
                    'jenis'    => 'Piutang asesi',
                    'id'       => $p->id,
                    'label'    => $nama,
                    'tanggal'  => $tgl,
                    'nominal'  => (float) $p->amount,
                    'catatan'  => '',
                    'user_id'  => $p->verified_by,
                    'jalankan' => fn () => $jurnal->jurnalPiutangAsesi($p->fresh(['asesmen.skema']), $tgl),
                ];
            }

            if (!$this->ada(Payment::class, $p->id)) {
                $tgl = $this->tanggal($p->verified_at);
                $tugas[] = [
                    'jenis'    => 'Pelunasan asesi',
                    'id'       => $p->id,
                    'label'    => $nama,
                    'tanggal'  => $tgl,
                    'nominal'  => (float) $p->amount,
                    'catatan'  => $tgl ? '' : 'DILEWATI: tanggal verifikasi kosong',
                    'user_id'  => $p->verified_by,
                    'jalankan' => $tgl ? fn () => $jurnal->jurnalPiutangLunas($p->fresh(['asesmen.skema']), $tgl) : null,
                ];
            }
        }

        return $tugas;
    }
}

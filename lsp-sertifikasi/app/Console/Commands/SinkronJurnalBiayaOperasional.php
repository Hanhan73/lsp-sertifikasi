<?php

namespace App\Console\Commands;

use App\Models\BiayaOperasional;
use App\Models\ChartOfAccount;
use App\Models\JournalEntry;
use App\Models\JournalEntryLine;
use App\Models\User;
use App\Services\JournalService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Cocokkan biaya operasional dengan jurnalnya (laporan keuangan membaca beban operasional dari jurnal 5-002).
 *
 *   php artisan keuangan:sinkron-biaya-ops              → hanya menampilkan (tidak mengubah apa pun)
 *   php artisan keuangan:sinkron-biaya-ops --perbaiki   → buat jurnal yang hilang / buat ulang yang tidak cocok
 *   php artisan keuangan:sinkron-biaya-ops --perbaiki --id=5
 *
 * Status per biaya:
 *   OK      jurnal ada dan nominal + tanggal cocok
 *   HILANG  belum ada jurnal sama sekali
 *   BEDA    jurnal ada tapi nominal/tanggal tidak sama dengan data biaya (mis. data pernah diedit)
 */
class SinkronJurnalBiayaOperasional extends Command
{
    protected $signature = 'keuangan:sinkron-biaya-ops
                            {--perbaiki : Buat jurnal yang hilang dan buat ulang jurnal yang tidak cocok}
                            {--id= : Proses satu biaya operasional saja}';

    protected $description = 'Cek & perbaiki jurnal biaya operasional (Dr. 5-002 Beban Operasional / Cr. 1-002 Bank)';

    public function handle(JournalService $jurnal): int
    {
        $akunKurang = collect(['5-002', '1-002'])
            ->reject(fn ($kode) => ChartOfAccount::where('kode', $kode)->exists());
        if ($akunKurang->isNotEmpty()) {
            $this->error('Akun belum ada di Chart of Account: ' . $akunKurang->implode(', '));
            $this->line('Jalankan dulu: php artisan db:seed --class=ChartOfAccountSeeder  (aman, insertOrIgnore)');
            return self::FAILURE;
        }

        $biayas = BiayaOperasional::query()
            ->when($this->option('id'), fn ($q, $id) => $q->whereKey((int) $id))
            ->orderBy('tanggal')->orderBy('id')
            ->get();

        if ($biayas->isEmpty()) {
            $this->info('Tidak ada biaya operasional.');
            return self::SUCCESS;
        }

        $baris = $biayas->map(fn (BiayaOperasional $b) => [$b, $this->status($b)]);

        $this->table(
            ['ID', 'Nomor', 'Tanggal', 'Total', 'Status', 'Keterangan'],
            $baris->map(fn ($r) => [
                $r[0]->id,
                $r[0]->nomor,
                $r[0]->tanggal?->format('d/m/Y'),
                'Rp ' . number_format($r[0]->total, 0, ',', '.'),
                $r[1]['status'],
                $r[1]['ket'],
            ])
        );

        $perlu = $baris->filter(fn ($r) => $r[1]['status'] !== 'OK');
        $this->line(sprintf('OK: %d | Hilang: %d | Beda: %d | Total perlu diperbaiki: Rp %s',
            $baris->where('1.status', 'OK')->count(),
            $baris->where('1.status', 'HILANG')->count(),
            $baris->where('1.status', 'BEDA')->count(),
            number_format($perlu->sum(fn ($r) => $r[0]->total), 0, ',', '.')
        ));

        if ($perlu->isEmpty()) {
            $this->info('Semua biaya operasional sudah punya jurnal yang cocok.');
            return self::SUCCESS;
        }

        if (!$this->option('perbaiki')) {
            $this->newLine();
            $this->comment('Belum ada yang diubah. Jalankan dengan --perbaiki untuk membuat/membuat ulang jurnal di atas.');
            return self::SUCCESS;
        }

        if (!$this->confirm("Buat/buat ulang jurnal untuk {$perlu->count()} biaya operasional?", true)) {
            $this->line('Dibatalkan.');
            return self::SUCCESS;
        }

        $cadangan = User::whereIn('role', ['bendahara', 'admin'])->orderBy('id')->first();
        $berhasil = 0;
        $gagal    = 0;

        foreach ($perlu as [$biaya]) {
            try {
                // Jurnal dicatat atas nama pembuat biaya (kolom created_by wajib diisi)
                $user = ($biaya->created_by ? User::find($biaya->created_by) : null) ?? $cadangan;
                if (!$user) {
                    throw new \RuntimeException('Tidak ada user bendahara/admin untuk dicatat sebagai pembuat jurnal.');
                }
                Auth::setUser($user);

                DB::transaction(function () use ($jurnal, $biaya) {
                    $jurnal->hapusJurnal(BiayaOperasional::class, $biaya->id);
                    $jurnal->jurnalBiayaOperasional($biaya);
                });
                $this->info("  ✔ #{$biaya->id} {$biaya->nomor} — jurnal dibuat");
                $berhasil++;
            } catch (\Throwable $e) {
                $this->error("  ✘ #{$biaya->id} {$biaya->nomor} — GAGAL: {$e->getMessage()}");
                $gagal++;
            }
        }

        $this->newLine();
        $this->info("Selesai. Berhasil: {$berhasil} | Gagal: {$gagal}");

        return $gagal > 0 ? self::FAILURE : self::SUCCESS;
    }

    /** @return array{status: string, ket: string} */
    private function status(BiayaOperasional $b): array
    {
        $entries = JournalEntry::where('ref_type', BiayaOperasional::class)->where('ref_id', $b->id)->get();
        if ($entries->isEmpty()) {
            return ['status' => 'HILANG', 'ket' => 'belum ada jurnal'];
        }

        $beda = [];
        if ($entries->count() > 1) {
            $beda[] = "{$entries->count()} jurnal (dobel)";
        }

        $debit = (int) JournalEntryLine::whereIn('journal_entry_id', $entries->pluck('id'))->sum('debit');
        if ($debit !== (int) $b->total) {
            $beda[] = 'nominal jurnal Rp ' . number_format($debit, 0, ',', '.');
        }

        $tglJurnal = \Illuminate\Support\Carbon::parse($entries->first()->tanggal)->toDateString();
        if ($tglJurnal !== $b->tanggal?->toDateString()) {
            $beda[] = 'tanggal jurnal ' . \Illuminate\Support\Carbon::parse($tglJurnal)->format('d/m/Y');
        }

        return $beda
            ? ['status' => 'BEDA', 'ket' => implode('; ', $beda)]
            : ['status' => 'OK', 'ket' => ''];
    }
}

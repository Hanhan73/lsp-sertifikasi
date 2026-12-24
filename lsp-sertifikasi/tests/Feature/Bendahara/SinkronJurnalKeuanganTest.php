<?php

namespace Tests\Feature\Bendahara;

use App\Models\HonorPayment;
use App\Models\JournalEntry;
use App\Models\JournalEntryLine;
use App\Models\Payment;
use Database\Seeders\ChartOfAccountSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesPraAsesmenFixtures;
use Tests\TestCase;

/**
 * keuangan:sinkron-jurnal — membuat jurnal honor & pembayaran asesi yang hilang
 * dengan tanggal transaksi asli.
 */
class SinkronJurnalKeuanganTest extends TestCase
{
    use RefreshDatabase, MakesPraAsesmenFixtures;

    private function siapkan(): array
    {
        $this->seed(ChartOfAccountSeeder::class);
        [, $asesor] = $this->makeAsesorUser();
        $bendahara  = $this->makeUserWithRole('bendahara');

        $asesmens = $this->makeBatch(3, true, 'pra_asesmen_started');
        $schedule = $this->makeScheduleFor($asesmens, $asesor);
        $schedule->update(['approval_status' => 'approved', 'assessment_date' => today()->subDays(2)]);

        // Kwitansi dibuat lewat alur normal, lalu dibuat "lunas" dan jurnalnya dihapus (simulasi data lama)
        $this->actingAs($bendahara)->post(route('bendahara.honor.store', $asesor), [
            'schedule_ids'  => [$schedule->id],
            'honor_amounts' => [$schedule->id => '100.000'],
        ])->assertSessionHasNoErrors();

        $honor = HonorPayment::where('asesor_id', $asesor->id)->firstOrFail();
        $honor->forceFill([
            'tanggal_kwitansi' => '2026-02-10',
            'status'           => 'sudah_dibayar',
            'dibayar_at'       => '2026-02-15 10:00:00',
            'dibayar_oleh'     => $bendahara->id,
        ])->save();

        $bayar = Payment::create([
            'asesmen_id'  => $asesmens[0]->id,
            'amount'      => 750000,
            'method'      => 'transfer',
            'status'      => 'verified',
            'verified_by' => $bendahara->id,
            'verified_at' => '2026-03-05 09:00:00',
        ]);
        $bayar->forceFill(['created_at' => '2026-03-01 08:00:00'])->save();

        // Pembayaran akun dummy: tidak boleh ikut
        $asesmens[1]->user->forceFill(['is_dummy' => true])->save();
        Payment::create([
            'asesmen_id' => $asesmens[1]->id, 'amount' => 500000, 'method' => 'transfer',
            'status' => 'verified', 'verified_by' => $bendahara->id, 'verified_at' => '2026-03-06 09:00:00',
        ]);

        JournalEntryLine::query()->delete();
        JournalEntry::query()->delete();

        return [$honor, $bayar];
    }

    private function tanggalJurnal(string $refType, int $id): ?string
    {
        return JournalEntry::where('ref_type', $refType)->where('ref_id', $id)->first()?->tanggal?->toDateString();
    }

    public function test_tanpa_perbaiki_hanya_menampilkan(): void
    {
        $this->siapkan();

        $this->artisan('keuangan:sinkron-jurnal')
            ->expectsOutputToContain('Belum ada yang diubah')
            ->assertSuccessful();

        $this->assertSame(0, JournalEntry::count());
    }

    public function test_perbaiki_membuat_jurnal_dengan_tanggal_asli(): void
    {
        [$honor, $bayar] = $this->siapkan();

        $this->artisan('keuangan:sinkron-jurnal --perbaiki')
            ->expectsConfirmation('Buat 4 jurnal yang hilang?', 'yes')
            ->expectsOutputToContain('Berhasil: 4 | Gagal: 0')
            ->assertSuccessful();

        $this->assertSame('2026-02-10', $this->tanggalJurnal(HonorPayment::class . '_dibuat', $honor->id));
        $this->assertSame('2026-02-15', $this->tanggalJurnal(HonorPayment::class, $honor->id));
        $this->assertSame('2026-03-01', $this->tanggalJurnal(Payment::class . '_piutang', $bayar->id));
        $this->assertSame('2026-03-05', $this->tanggalJurnal(Payment::class, $bayar->id));
        $this->assertSame(4, JournalEntry::count(), 'Pembayaran akun dummy tidak dijurnal.');

        $this->artisan('keuangan:sinkron-jurnal')
            ->expectsOutput('Tidak ada jurnal yang hilang.')
            ->assertSuccessful();
    }

    public function test_jenis_honor_saja(): void
    {
        $this->siapkan();

        $this->artisan('keuangan:sinkron-jurnal --perbaiki --jenis=honor')
            ->expectsConfirmation('Buat 2 jurnal yang hilang?', 'yes')
            ->assertSuccessful();

        $this->assertSame(0, JournalEntry::where('ref_type', 'like', Payment::class . '%')->count());
        $this->assertSame(2, JournalEntry::count());
    }
}

<?php

namespace Tests\Feature\Bendahara;

use App\Models\BiayaOperasional;
use App\Models\ChartOfAccount;
use App\Models\CollectivePayment;
use App\Models\HonorPayment;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\JournalEntryLine;
use App\Models\OtherReceivable;
use App\Models\Payment;
use App\Models\PendapatanLuar;
use Database\Seeders\ChartOfAccountSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesPraAsesmenFixtures;
use Tests\TestCase;

/**
 * keuangan:sinkron-jurnal — membuat jurnal yang hilang (semua jenis transaksi) dengan tanggal asli.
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

        $this->hapusSemuaJurnal();

        return [$honor, $bayar, $bendahara, $asesmens];
    }

    private function hapusSemuaJurnal(): void
    {
        JournalEntryLine::query()->delete();
        JournalEntry::query()->delete();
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

    public function test_jenis_lain_kolektif_piutang_pendapatan_biaya_ops(): void
    {
        [, , $bendahara, $asesmens] = $this->siapkan();
        $tuk = $asesmens[0]->tuk;

        $invoice = Invoice::create([
            'invoice_number' => 'INV/001', 'sequence_number' => 1, 'invoice_year' => 2026,
            'batch_ids' => [$asesmens[0]->collective_batch_id], 'tuk_id' => $tuk->id,
            'issued_by' => $bendahara->id, 'issued_at' => '2026-01-20 10:00:00',
            'recipient_name' => $tuk->name, 'items' => [], 'total_amount' => 3000000, 'status' => 'sent',
        ]);
        $angsuran = CollectivePayment::create([
            'invoice_id' => $invoice->id, 'batch_id' => $asesmens[0]->collective_batch_id, 'tuk_id' => $tuk->id,
            'installment_number' => 1, 'amount' => 1000000, 'status' => 'verified',
            'verified_by' => $bendahara->id, 'verified_at' => '2026-01-25 10:00:00',
        ]);
        $draft = Invoice::create([ // draft belum jadi piutang → tidak ikut
            'invoice_number' => 'INV/002', 'sequence_number' => 2, 'invoice_year' => 2026,
            'batch_ids' => [], 'tuk_id' => $tuk->id, 'issued_by' => $bendahara->id, 'issued_at' => now(),
            'recipient_name' => $tuk->name, 'items' => [], 'total_amount' => 999, 'status' => 'draft',
        ]);

        $piutang = OtherReceivable::create([
            'coa_id' => ChartOfAccount::where('kode', '1-004')->value('id'), 'jenis' => 'pinjaman',
            'nama_pihak' => 'Pak Budi', 'uraian' => 'Pinjaman', 'jumlah' => 200000,
            'tanggal' => '2026-01-05', 'status' => 'lunas', 'tanggal_lunas' => '2026-02-01',
            'jumlah_lunas' => 200000, 'created_by' => $bendahara->id,
        ]);
        $pendapatan = PendapatanLuar::create([
            'tanggal' => '2026-04-02', 'uraian' => 'Sewa ruang', 'jumlah' => 400000,
            'coa_id' => ChartOfAccount::where('kode', '4-001')->value('id'),
            'bukti_path' => 'x.pdf', 'bukti_name' => 'x.pdf', 'created_by' => $bendahara->id,
        ]);
        $biaya = BiayaOperasional::create([
            'nomor' => 'BO-001', 'tanggal' => '2026-04-10', 'uraian' => 'ATK', 'nama_penerima' => 'Toko',
            'tarif' => 50000, 'jumlah' => 2, 'total' => 100000, 'created_by' => $bendahara->id,
        ]);

        $this->artisan('keuangan:sinkron-jurnal --perbaiki --jenis=kolektif')
            ->expectsConfirmation('Buat 2 jurnal yang hilang?', 'yes')->assertSuccessful();
        $this->artisan('keuangan:sinkron-jurnal --perbaiki --jenis=piutang')
            ->expectsConfirmation('Buat 2 jurnal yang hilang?', 'yes')->assertSuccessful();
        $this->artisan('keuangan:sinkron-jurnal --perbaiki --jenis=pendapatan')
            ->expectsConfirmation('Buat 1 jurnal yang hilang?', 'yes')->assertSuccessful();
        $this->artisan('keuangan:sinkron-jurnal --perbaiki --jenis=biaya-ops')
            ->expectsConfirmation('Buat 1 jurnal yang hilang?', 'yes')->assertSuccessful();

        $this->assertSame('2026-01-20', $this->tanggalJurnal(Invoice::class . '_piutang', $invoice->id));
        $this->assertSame('2026-01-25', $this->tanggalJurnal(CollectivePayment::class, $angsuran->id));
        $this->assertNull($this->tanggalJurnal(Invoice::class . '_piutang', $draft->id));
        $this->assertSame('2026-01-05', $this->tanggalJurnal(OtherReceivable::class, $piutang->id));
        $this->assertSame('2026-02-01', $this->tanggalJurnal(OtherReceivable::class . '_lunas', $piutang->id));
        $this->assertSame('2026-04-02', $this->tanggalJurnal(PendapatanLuar::class, $pendapatan->id));
        $this->assertSame('2026-04-10', $this->tanggalJurnal(BiayaOperasional::class, $biaya->id));
    }

    public function test_jurnal_tidak_cocok_dihapus_atau_dibuat_ulang(): void
    {
        [$honor, , $bendahara] = $this->siapkan();
        $this->artisan('keuangan:sinkron-jurnal --perbaiki')->expectsConfirmation('Buat 4 jurnal yang hilang?', 'yes');

        // 1) nominal kwitansi berubah setelah dijurnal → jurnal dibuat ulang dengan nominal baru
        $honor->forceFill(['total' => 250000])->save();
        // 2) jurnal "dibayar" untuk kwitansi yang sudah dihapus → jurnalnya dihapus
        $this->actingAs($bendahara);
        $yatim = JournalEntry::create([
            'tanggal' => '2026-05-01', 'nomor' => 'JU-YATIM', 'keterangan' => 'yatim',
            'ref_type' => HonorPayment::class, 'ref_id' => 99999, 'created_by' => $bendahara->id,
        ]);
        JournalEntryLine::create(['journal_entry_id' => $yatim->id,
            'chart_of_account_id' => ChartOfAccount::where('kode', '2-001')->value('id'), 'debit' => 1170000, 'kredit' => 0]);
        JournalEntryLine::create(['journal_entry_id' => $yatim->id,
            'chart_of_account_id' => ChartOfAccount::where('kode', '1-002')->value('id'), 'debit' => 0, 'kredit' => 1170000]);

        $this->artisan('keuangan:sinkron-jurnal')
            ->expectsOutputToContain('JURNAL TIDAK COCOK')
            ->assertSuccessful();

        $this->artisan('keuangan:sinkron-jurnal --perbaiki')
            ->expectsConfirmation('Perbaiki 3 jurnal yang tidak cocok?', 'yes')
            ->expectsOutputToContain('Berhasil: 3 | Gagal: 0')
            ->assertSuccessful();

        $this->assertNull(JournalEntry::find($yatim->id));
        foreach ([HonorPayment::class . '_dibuat', HonorPayment::class] as $ref) {
            $e = JournalEntry::where('ref_type', $ref)->where('ref_id', $honor->id)->withSum('lines as d', 'debit')->first();
            $this->assertSame(250000.0, (float) $e->d);
        }
        $this->assertSame('2026-02-10', $this->tanggalJurnal(HonorPayment::class . '_dibuat', $honor->id));
        $this->assertSame('2026-02-15', $this->tanggalJurnal(HonorPayment::class, $honor->id));

        $this->artisan('keuangan:sinkron-jurnal')
            ->expectsOutput('Tidak ada jurnal yang tidak cocok.')->assertSuccessful();
    }

    public function test_jurnal_lama_akun_dummy_dihapus(): void
    {
        [, , $bendahara, $asesmens] = $this->siapkan();
        $this->artisan('keuangan:sinkron-jurnal --perbaiki')->expectsConfirmation('Buat 4 jurnal yang hilang?', 'yes');

        // Jurnal piutang akun dummy dari masa sebelum aturan dummy
        $this->actingAs($bendahara);
        $dummyPay = Payment::where('asesmen_id', $asesmens[1]->id)->firstOrFail();
        app(\App\Services\JournalService::class)->jurnalPiutangAsesi($dummyPay->fresh(['asesmen.skema']));

        $this->artisan('keuangan:sinkron-jurnal --perbaiki')
            ->expectsConfirmation('Perbaiki 1 jurnal yang tidak cocok?', 'yes')
            ->expectsOutputToContain('Berhasil: 1 | Gagal: 0')
            ->assertSuccessful();

        $this->assertFalse(JournalEntry::existsFor(Payment::class . '_piutang', $dummyPay->id));
        $this->assertSame(4, JournalEntry::count());
    }

    public function test_dashboard_bendahara_memperingatkan_jurnal_hilang(): void
    {
        [, , $bendahara] = $this->siapkan();

        $this->actingAs($bendahara)->get(route('bendahara.dashboard'))
            ->assertOk()
            ->assertSee('Ada 4 transaksi yang belum tercatat di jurnal keuangan')
            ->assertSee('Honor dibuat: 1');

        $this->artisan('keuangan:sinkron-jurnal --perbaiki')->expectsConfirmation('Buat 4 jurnal yang hilang?', 'yes');

        $this->actingAs($bendahara)->get(route('bendahara.dashboard'))
            ->assertOk()->assertDontSee('belum tercatat di jurnal keuangan');
    }
}

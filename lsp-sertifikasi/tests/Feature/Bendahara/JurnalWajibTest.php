<?php

namespace Tests\Feature\Bendahara;

use App\Models\ChartOfAccount;
use App\Models\HonorPayment;
use App\Models\JournalEntry;
use App\Models\OtherReceivable;
use App\Models\Payment;
use Database\Seeders\ChartOfAccountSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\MakesPraAsesmenFixtures;
use Tests\TestCase;

/**
 * Transaksi keuangan tidak boleh tersimpan tanpa jurnal: kalau jurnal gagal, transaksinya dibatalkan
 * dan bendahara melihat pesan error (dulu: tersimpan diam-diam tanpa jurnal).
 */
class JurnalWajibTest extends TestCase
{
    use RefreshDatabase, MakesPraAsesmenFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ChartOfAccountSeeder::class);
        Storage::fake('private');
    }

    private function hapusAkun(string $kode): void
    {
        ChartOfAccount::where('kode', $kode)->delete();
    }

    private function siapkanHonor(): array
    {
        [, $asesor] = $this->makeAsesorUser();
        $schedule = $this->makeScheduleFor($this->makeBatch(3, true, 'pra_asesmen_started'), $asesor);
        $schedule->update(['approval_status' => 'approved', 'assessment_date' => today()->subDays(2)]);

        return [$asesor, $schedule->fresh(), $this->makeUserWithRole('bendahara')];
    }

    private function buatKwitansi($asesor, $schedule, $bendahara)
    {
        return $this->actingAs($bendahara)->post(route('bendahara.honor.store', $asesor), [
            'schedule_ids'  => [$schedule->id],
            'honor_amounts' => [$schedule->id => '100.000'],
        ]);
    }

    private function paymentPending(bool $dummy = false): Payment
    {
        $asesmen = $this->makeBatch(1, true, 'payment_pending')->first();
        if ($dummy) {
            $asesmen->user->forceFill(['is_dummy' => true])->save();
        }

        return Payment::create([
            'asesmen_id' => $asesmen->id, 'amount' => 500000, 'method' => 'transfer', 'status' => 'pending',
        ]);
    }

    public function test_kwitansi_honor_dibatalkan_kalau_jurnal_gagal(): void
    {
        [$asesor, $schedule, $bendahara] = $this->siapkanHonor();
        $this->hapusAkun('2-001');

        $this->buatKwitansi($asesor, $schedule, $bendahara)->assertSessionHas('error');

        $this->assertSame(0, HonorPayment::count());
    }

    public function test_upload_bukti_honor_dibatalkan_kalau_jurnal_gagal(): void
    {
        [$asesor, $schedule, $bendahara] = $this->siapkanHonor();
        $this->buatKwitansi($asesor, $schedule, $bendahara)->assertSessionHasNoErrors();
        $honor = HonorPayment::firstOrFail();
        $this->hapusAkun('1-002');

        $this->actingAs($bendahara)->post(route('bendahara.honor.payment.bukti', $honor), [
            'bukti_transfer' => UploadedFile::fake()->create('bukti.pdf', 50, 'application/pdf'),
        ])->assertSessionHas('error');

        $honor->refresh();
        $this->assertSame('menunggu_pembayaran', $honor->status);
        $this->assertNull($honor->bukti_transfer_path);
        $this->assertSame([], Storage::disk('private')->allFiles(), 'File yang terlanjur diunggah ikut dibuang.');
    }

    public function test_potongan_cicilan_yang_melunasi_hutang_membuat_jurnal_pelunasan(): void
    {
        [$asesor, $schedule, $bendahara] = $this->siapkanHonor();
        $this->buatKwitansi($asesor, $schedule, $bendahara)->assertSessionHasNoErrors();
        $honor = HonorPayment::firstOrFail();

        $hutang = OtherReceivable::create([
            'coa_id' => ChartOfAccount::where('kode', '1-004')->value('id'), 'jenis' => 'pinjaman',
            'asesor_id' => $asesor->id, 'nama_pihak' => 'Asesor', 'uraian' => 'Pinjaman', 'jumlah' => 100000,
            'tanggal' => today()->subMonth(), 'status' => 'outstanding', 'created_by' => $bendahara->id,
        ]);

        $this->actingAs($bendahara)->post(route('bendahara.honor.payment.bukti', $honor), [
            'bukti_transfer'          => UploadedFile::fake()->create('bukti.pdf', 50, 'application/pdf'),
            'deduction_receivable_id' => $hutang->id,
            'deduction_amount'        => 100000,
        ])->assertSessionHas('success');

        $this->assertSame('lunas', $hutang->fresh()->status);
        $this->assertTrue(JournalEntry::existsFor(HonorPayment::class, $honor->id));
        $this->assertTrue(JournalEntry::existsFor(OtherReceivable::class . '_lunas', $hutang->id));

        // Ganti bukti dengan cicilan lagi → ditolak (cicilan tidak boleh terpotong dua kali)
        $this->actingAs($bendahara)->post(route('bendahara.honor.payment.bukti', $honor), [
            'bukti_transfer'          => UploadedFile::fake()->create('bukti2.pdf', 50, 'application/pdf'),
            'deduction_receivable_id' => $hutang->id,
            'deduction_amount'        => 1000,
        ])->assertSessionHasErrors('deduction_amount');
        $this->assertSame(100000.0, (float) $hutang->fresh()->jumlah_lunas);

        // Ganti bukti tanpa cicilan → potongan lama tetap tercatat, file lama dibuang
        $lama = $honor->fresh()->bukti_transfer_path;
        $this->actingAs($bendahara)->post(route('bendahara.honor.payment.bukti', $honor), [
            'bukti_transfer' => UploadedFile::fake()->create('bukti3.pdf', 50, 'application/pdf'),
        ])->assertSessionHas('success');
        $this->assertSame(100000.0, (float) $honor->fresh()->deduction_amount);
        Storage::disk('private')->assertMissing($lama);
    }

    public function test_verifikasi_pembayaran_dibatalkan_kalau_jurnal_gagal(): void
    {
        $payment   = $this->paymentPending();
        $bendahara = $this->makeUserWithRole('bendahara');
        $this->hapusAkun('1-003');

        $this->actingAs($bendahara)->post(route('bendahara.payments.verify', $payment))
            ->assertSessionHas('error');

        $this->assertSame('pending', $payment->fresh()->status);
    }

    public function test_verifikasi_pembayaran_membuat_piutang_dan_pelunasan(): void
    {
        $payment   = $this->paymentPending();
        $bendahara = $this->makeUserWithRole('bendahara');

        $this->actingAs($bendahara)->post(route('bendahara.payments.verify', $payment))
            ->assertSessionHas('success');

        $this->assertSame('verified', $payment->fresh()->status);
        $this->assertTrue(JournalEntry::existsFor(Payment::class . '_piutang', $payment->id));
        $this->assertTrue(JournalEntry::existsFor(Payment::class, $payment->id));
    }

    public function test_verifikasi_pembayaran_akun_dummy_tanpa_jurnal(): void
    {
        $payment   = $this->paymentPending(dummy: true);
        $bendahara = $this->makeUserWithRole('bendahara');

        $this->actingAs($bendahara)->post(route('bendahara.payments.verify', $payment))
            ->assertSessionHas('success');

        $this->assertSame('verified', $payment->fresh()->status);
        $this->assertSame(0, JournalEntry::count());
    }

    public function test_hapus_kwitansi_bercicilan_membatalkan_jurnal_pelunasan_hutang(): void
    {
        [$asesor, $schedule, $bendahara] = $this->siapkanHonor();
        $this->buatKwitansi($asesor, $schedule, $bendahara)->assertSessionHasNoErrors();
        $honor  = HonorPayment::firstOrFail();
        $hutang = OtherReceivable::create([
            'coa_id' => ChartOfAccount::where('kode', '1-004')->value('id'), 'jenis' => 'pinjaman',
            'asesor_id' => $asesor->id, 'nama_pihak' => 'Asesor', 'uraian' => 'Pinjaman', 'jumlah' => 100000,
            'tanggal' => today()->subMonth(), 'status' => 'outstanding', 'created_by' => $bendahara->id,
        ]);
        $this->actingAs($bendahara)->post(route('bendahara.honor.payment.bukti', $honor), [
            'bukti_transfer'          => UploadedFile::fake()->create('bukti.pdf', 50, 'application/pdf'),
            'deduction_receivable_id' => $hutang->id,
            'deduction_amount'        => 100000,
        ])->assertSessionHas('success');
        $this->assertTrue(JournalEntry::existsFor(OtherReceivable::class . '_lunas', $hutang->id));

        $this->actingAs($bendahara)->deleteJson(route('bendahara.honor.payment.destroy', $honor))->assertOk();

        $this->assertSame('outstanding', $hutang->fresh()->status);
        $this->assertFalse(JournalEntry::existsFor(OtherReceivable::class . '_lunas', $hutang->id));
        $this->assertSame([], Storage::disk('private')->allFiles());
    }

    public function test_pembayaran_terverifikasi_tidak_bisa_ditimpa_upload_ulang_atau_ditolak(): void
    {
        $payment   = $this->paymentPending();
        $asesmen   = $payment->asesmen;
        $asesmen->update(['is_collective' => false, 'fee_amount' => 500000]);
        $bendahara = $this->makeUserWithRole('bendahara');

        $this->actingAs($bendahara)->post(route('bendahara.payments.verify', $payment))->assertSessionHas('success');
        $this->assertSame('data_completed', $asesmen->fresh()->status);

        // Asesi mencoba upload ulang → ditolak, pembayaran tetap verified
        $this->actingAs($asesmen->user)->post(route('asesi.payment.upload-bukti'), [
            'proof'  => UploadedFile::fake()->create('bukti.pdf', 50, 'application/pdf'),
            'method' => 'transfer',
        ])->assertRedirect();
        $this->assertSame('verified', $payment->fresh()->status);

        // Admin menolak pembayaran yang sudah dijurnal lunas → ditolak
        $this->actingAs($this->makeAdmin())->post(route('admin.payments.verify', $payment), ['status' => 'rejected'])
            ->assertSessionHas('error');
        $this->assertSame('verified', $payment->fresh()->status);
    }

    public function test_verifikasi_oleh_admin_juga_membuat_jurnal(): void
    {
        $payment = $this->paymentPending();

        $this->actingAs($this->makeAdmin())->post(route('admin.payments.verify', $payment), ['status' => 'verified'])
            ->assertSessionHas('success');

        $this->assertTrue(JournalEntry::existsFor(Payment::class . '_piutang', $payment->id));
        $this->assertTrue(JournalEntry::existsFor(Payment::class, $payment->id));
    }
}

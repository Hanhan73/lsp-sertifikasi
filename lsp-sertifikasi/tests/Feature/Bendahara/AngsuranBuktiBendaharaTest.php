<?php

namespace Tests\Feature\Bendahara;

use App\Models\CollectivePayment;
use App\Models\Invoice;
use App\Models\JournalEntry;
use Database\Seeders\ChartOfAccountSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\MakesPraAsesmenFixtures;
use Tests\TestCase;

/** Bendahara mencatat pembayaran TUK; tanpa bukti tidak ada Acc maupun kwitansi. */
class AngsuranBuktiBendaharaTest extends TestCase
{
    use RefreshDatabase, MakesPraAsesmenFixtures;

    private Invoice $invoice;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private');
        $batch = $this->makeBatch(1, false);
        $this->invoice = Invoice::create([
            'invoice_number' => 'INV/BKT/2026', 'sequence_number' => 1, 'invoice_year' => 2026,
            'batch_ids' => [$batch->first()->collective_batch_id], 'tuk_id' => $batch->first()->tuk_id,
            'issued_by' => $this->makeUserWithRole('bendahara')->id, 'issued_at' => now(),
            'recipient_name' => 'TUK', 'items' => [], 'total_amount' => 1000000, 'status' => 'sent',
        ]);
        $this->actingAs($this->makeUserWithRole('bendahara'));
    }

    private function angsuran(array $data = []): CollectivePayment
    {
        return CollectivePayment::create($data + [
            'invoice_id' => $this->invoice->id, 'tuk_id' => $this->invoice->tuk_id,
            'installment_number' => 1, 'amount' => 400000, 'status' => 'pending',
        ]);
    }

    private function kwitansi(?CollectivePayment $cp)
    {
        return $this->get(route('bendahara.payments.kolektif.invoice.kwitansi',
            array_filter([$this->invoice, 'payment_id' => $cp?->id, 'versi' => 'kosong'])));
    }

    public function test_tambah_angsuran_dengan_bukti(): void
    {
        $this->post(route('bendahara.payments.kolektif.angsuran.store', $this->invoice), [
            'amount' => 400000, 'proof' => UploadedFile::fake()->image('bukti.jpg'),
        ])->assertRedirect(route('bendahara.payments.kolektif.angsuran.index', $this->invoice));

        $cp = $this->invoice->collectivePayments()->first();
        $this->assertSame('pending', $cp->status);
        $this->assertNotNull($cp->proof_uploaded_at);
        Storage::disk('private')->assertExists($cp->proof_path);
    }

    public function test_tambah_angsuran_tanpa_bukti_tetap_tagihan_dan_tidak_bisa_acc(): void
    {
        $this->post(route('bendahara.payments.kolektif.angsuran.store', $this->invoice), ['amount' => 400000]);
        $cp = $this->invoice->collectivePayments()->first();
        $this->assertNull($cp->proof_path);

        $this->post(route('bendahara.payments.kolektif.angsuran.verify', $cp), ['action' => 'verify', 'bukti' => \App\Http\Controllers\Bendahara\BendaharaController::tandaBukti($cp->fresh())])->assertSessionHas('error');
        $this->assertSame('pending', $cp->fresh()->status);
        $this->get(route('bendahara.payments.kolektif.angsuran.index', $this->invoice))
            ->assertOk()->assertSee('Unggah Bukti');
    }

    public function test_unggah_bukti_untuk_angsuran_ditolak(): void
    {
        $lama = UploadedFile::fake()->image('lama.jpg')->store('collective-payments/' . $this->invoice->id, 'private');
        $cp = $this->angsuran(['proof_path' => $lama, 'status' => 'rejected', 'rejection_notes' => 'buram']);

        $this->post(route('bendahara.payments.kolektif.angsuran.upload-bukti', $cp), [
            'proof' => UploadedFile::fake()->create('bukti.pdf', 100, 'application/pdf'),
        ])->assertRedirect(route('bendahara.payments.kolektif.angsuran.index', $this->invoice));

        $cp->refresh();
        $this->assertSame('pending', $cp->status);
        $this->assertNull($cp->rejection_notes);
        $this->assertNotSame($lama, $cp->proof_path);
        Storage::disk('private')->assertExists($cp->proof_path);
        Storage::disk('private')->assertExists($lama); // bukti lama disimpan untuk jejak audit
    }

    public function test_unggah_bukti_wajib_file_dan_tidak_untuk_yang_terverifikasi(): void
    {
        $cp = $this->angsuran();
        $this->post(route('bendahara.payments.kolektif.angsuran.upload-bukti', $cp), [])->assertSessionHasErrors('proof');
        $this->post(route('bendahara.payments.kolektif.angsuran.upload-bukti', $cp), [
            'proof' => UploadedFile::fake()->create('x.exe', 10),
        ])->assertSessionHasErrors('proof');

        $ok = $this->angsuran(['installment_number' => 2, 'status' => 'verified', 'proof_path' => 'a.jpg', 'verified_at' => now()]);
        $this->post(route('bendahara.payments.kolektif.angsuran.upload-bukti', $ok), [
            'proof' => UploadedFile::fake()->image('b.jpg'),
        ])->assertSessionHas('error');
        $this->assertSame('a.jpg', $ok->fresh()->proof_path);
    }

    public function test_kwitansi_hanya_untuk_angsuran_terverifikasi_dengan_bukti(): void
    {
        $this->kwitansi(null)->assertNotFound();
        $this->kwitansi($this->angsuran(['proof_path' => 'a.jpg']))->assertForbidden();
        $this->kwitansi($this->angsuran(['installment_number' => 2, 'status' => 'verified', 'verified_at' => now()]))->assertForbidden();

        $path = UploadedFile::fake()->image('ok.jpg')->store('collective-payments/' . $this->invoice->id, 'private');
        $this->kwitansi($this->angsuran(['installment_number' => 3, 'status' => 'verified', 'proof_path' => $path, 'verified_at' => now()]))
            ->assertOk();
    }
    public function test_unggah_bukti_ditolak_bila_sudah_ada_bukti_menunggu_atau_invoice_draft(): void
    {
        $cp = $this->angsuran(['proof_path' => 'asli.jpg']);
        $this->post(route('bendahara.payments.kolektif.angsuran.upload-bukti', $cp), [
            'proof' => UploadedFile::fake()->image('ganti.jpg'),
        ])->assertSessionHas('error');
        $this->assertSame('asli.jpg', $cp->fresh()->proof_path);

        $this->invoice->update(['status' => 'draft']);
        $kosong = $this->angsuran(['installment_number' => 2]);
        $this->post(route('bendahara.payments.kolektif.angsuran.upload-bukti', $kosong), [
            'proof' => UploadedFile::fake()->image('b.jpg'),
        ])->assertSessionHas('error');
        $this->assertNull($kosong->fresh()->proof_path);
        $this->post(route('bendahara.payments.kolektif.angsuran.verify', $cp), ['action' => 'verify', 'bukti' => \App\Http\Controllers\Bendahara\BendaharaController::tandaBukti($cp->fresh())])->assertSessionHas('error');
        $this->assertSame('pending', $cp->fresh()->status);
    }

    public function test_hapus_hanya_angsuran_terakhir(): void
    {
        $path = UploadedFile::fake()->image('uji.jpg')->store('collective-payments/' . $this->invoice->id, 'private');
        $satu = $this->angsuran();
        $dua  = $this->angsuran(['installment_number' => 2, 'proof_path' => $path]);

        $this->delete(route('bendahara.payments.kolektif.angsuran.hapus', $satu))->assertSessionHas('error');
        $this->assertModelExists($satu);
        $this->get(route('bendahara.payments.kolektif.angsuran.index', $this->invoice))
            ->assertSee(route('bendahara.payments.kolektif.angsuran.hapus', $dua) . '"', false)
            ->assertDontSee(route('bendahara.payments.kolektif.angsuran.hapus', $satu) . '"', false);

        $this->delete(route('bendahara.payments.kolektif.angsuran.hapus', $dua))
            ->assertRedirect(route('bendahara.payments.kolektif.angsuran.index', $this->invoice));
        $this->assertModelMissing($dua);
        Storage::disk('private')->assertMissing($path);
        $this->assertDatabaseHas('audit_logs', ['action' => 'angsuran.hapus']);

        // setelah dihapus, angsuran berikutnya kembali bernomor 2
        $this->post(route('bendahara.payments.kolektif.angsuran.store', $this->invoice), ['amount' => 100000]);
        $this->assertSame([1, 2], $this->invoice->collectivePayments()->pluck('installment_number')->map(fn ($n) => (int) $n)->all());
    }

    public function test_hapus_angsuran_terverifikasi_menghapus_jurnal_dan_status_lunas(): void
    {
        $this->seed(ChartOfAccountSeeder::class);
        $path = UploadedFile::fake()->image('lunas.jpg')->store('collective-payments/' . $this->invoice->id, 'private');
        $cp = $this->angsuran(['amount' => 1000000, 'proof_path' => $path]);

        $this->post(route('bendahara.payments.kolektif.angsuran.verify', $cp), ['action' => 'verify', 'bukti' => \App\Http\Controllers\Bendahara\BendaharaController::tandaBukti($cp->fresh())])->assertSessionHas('success');
        $this->assertSame('paid', $this->invoice->fresh()->status);
        $this->assertTrue(JournalEntry::existsFor(CollectivePayment::class, $cp->id));
        // verifikasi kedua ditolak (sudah diproses), jurnal tidak dobel
        $this->post(route('bendahara.payments.kolektif.angsuran.verify', $cp), ['action' => 'verify', 'bukti' => \App\Http\Controllers\Bendahara\BendaharaController::tandaBukti($cp->fresh())])->assertSessionHas('error');

        $this->delete(route('bendahara.payments.kolektif.angsuran.hapus', $cp))->assertSessionHas('error');
        $this->assertModelExists($cp);
        $this->delete(route('bendahara.payments.kolektif.angsuran.hapus', $cp), ['alasan' => 'data uji coba'])->assertSessionHas('success');
        $this->assertModelMissing($cp);
        Storage::disk('private')->assertExists($path); // bukti keuangan tetap disimpan
        $this->assertDatabaseHas('audit_logs', ['action' => 'angsuran.hapus']);
        $this->assertFalse(JournalEntry::existsFor(CollectivePayment::class, $cp->id));
        $this->assertSame('sent', $this->invoice->fresh()->status);
    }

    public function test_acc_ditolak_bila_bukti_diganti_setelah_halaman_dibuka(): void
    {
        $this->seed(ChartOfAccountSeeder::class);
        $cp = $this->angsuran(['proof_path' => 'pertama.jpg', 'proof_uploaded_at' => now()->subHour()]);
        $tandaLama = \App\Http\Controllers\Bendahara\BendaharaController::tandaBukti($cp);
        $this->get(route('bendahara.payments.kolektif.angsuran.index', $this->invoice))->assertSee($tandaLama);

        // TUK mengganti bukti saat bendahara masih memeriksa
        $cp->update(['proof_path' => 'kedua.jpg', 'proof_uploaded_at' => now()]);

        $this->post(route('bendahara.payments.kolektif.angsuran.verify', $cp), ['action' => 'verify', 'bukti' => $tandaLama])
            ->assertSessionHas('error');
        $this->assertSame('pending', $cp->fresh()->status);
        $this->post(route('bendahara.payments.kolektif.angsuran.verify', $cp), ['action' => 'verify'])->assertSessionHasErrors('bukti');
    }
}

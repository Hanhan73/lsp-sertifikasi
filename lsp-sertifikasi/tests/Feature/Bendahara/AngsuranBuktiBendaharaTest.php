<?php

namespace Tests\Feature\Bendahara;

use App\Models\CollectivePayment;
use App\Models\Invoice;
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

        $this->post(route('bendahara.payments.kolektif.angsuran.verify', $cp), ['action' => 'verify'])->assertStatus(422);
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
        Storage::disk('private')->assertMissing($lama);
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
        ])->assertStatus(422);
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
}

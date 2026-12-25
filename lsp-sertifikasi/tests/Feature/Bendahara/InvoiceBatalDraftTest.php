<?php

namespace Tests\Feature\Bendahara;

use App\Models\AuditLog;
use App\Models\CollectivePayment;
use App\Models\Invoice;
use App\Models\JournalEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesPraAsesmenFixtures;
use Tests\TestCase;

/** Batalkan (hapus) invoice kolektif yang masih draft; batch kembali belum ber-invoice. */
class InvoiceBatalDraftTest extends TestCase
{
    use RefreshDatabase, MakesPraAsesmenFixtures;

    private int $nomor = 7;

    private function invoiceUntuk($batch, string $status = 'draft'): Invoice
    {
        $a = $batch->first();
        return Invoice::create([
            'invoice_number' => $this->nomor . '/INV', 'sequence_number' => $this->nomor++, 'invoice_year' => 2026,
            'batch_ids' => [$a->collective_batch_id], 'tuk_id' => $a->tuk_id,
            'issued_by' => $this->makeUserWithRole('bendahara')->id, 'issued_at' => now(), 'recipient_name' => 'SMK',
            'items' => [['skema_id' => $a->skema_id, 'skema_name' => 'Skema', 'jumlah' => $batch->count(),
                         'harga_satuan' => 100000, 'subtotal' => 100000 * $batch->count()]],
            'total_amount' => 100000 * $batch->count(), 'status' => $status,
        ]);
    }

    private function angsuran(Invoice $inv, int $ke, array $timpa = []): CollectivePayment
    {
        return CollectivePayment::create(array_merge([
            'invoice_id' => $inv->id, 'batch_id' => $inv->batch_ids[0], 'tuk_id' => $inv->tuk_id,
            'installment_number' => $ke, 'amount' => 100000, 'due_date' => today(), 'status' => 'pending',
        ], $timpa));
    }

    public function test_draft_dibatalkan_beserta_angsuran_dan_batch_bisa_diinvoice_lagi(): void
    {
        $batch = $this->makeBatch(3, false, 'registered');
        $batchId = $batch->first()->collective_batch_id;
        $inv = $this->invoiceUntuk($batch);
        $this->angsuran($inv, 1);
        $this->angsuran($inv, 2);
        $this->actingAs($this->makeUserWithRole('bendahara'));

        $this->get(route('bendahara.payments.kolektif.detail', $inv))->assertOk()
            ->assertSee('Batalkan Invoice')->assertSee(route('bendahara.payments.kolektif.invoice.hapus', $inv));

        $this->delete(route('bendahara.payments.kolektif.invoice.hapus', $inv))
            ->assertRedirect(route('bendahara.payments.kolektif.tuk', $inv->tuk_id))
            ->assertSessionHas('success');

        $this->assertNull(Invoice::find($inv->id));
        $this->assertSame(0, CollectivePayment::where('invoice_id', $inv->id)->count());
        $this->assertFalse(Invoice::whereJsonContains('batch_ids', $batchId)->exists());
        $log = AuditLog::where('action', 'invoice.batal_draft')->firstOrFail();
        $this->assertSame('7/INV', $log->properties['nomor']);
        $this->assertSame(2, $log->properties['angsuran_dihapus']);

        // Batch bisa dibuatkan invoice lagi.
        $this->post(route('bendahara.payments.kolektif.invoice.bulk', $inv->tuk_id), ['batch_ids' => [$batchId]])
            ->assertSessionHas('success');
        $this->assertTrue(Invoice::whereJsonContains('batch_ids', $batchId)->exists());
    }

    public function test_ditolak_bila_terkirim_atau_angsuran_sudah_dibayar(): void
    {
        $this->actingAs($this->makeUserWithRole('bendahara'));

        $terkirim = $this->invoiceUntuk($this->makeBatch(1, false, 'registered'), 'sent');
        $this->get(route('bendahara.payments.kolektif.detail', $terkirim))->assertOk()->assertDontSee('Batalkan Invoice');
        $this->delete(route('bendahara.payments.kolektif.invoice.hapus', $terkirim))->assertSessionHas('error');
        $this->assertNotNull(Invoice::find($terkirim->id));

        $draft = $this->invoiceUntuk($this->makeBatch(1, false, 'registered'));
        $cp = $this->angsuran($draft, 1, ['proof_path' => 'bukti/x.png']);
        $this->get(route('bendahara.payments.kolektif.detail', $draft))->assertOk()->assertDontSee('Batalkan Invoice');
        $this->delete(route('bendahara.payments.kolektif.invoice.hapus', $draft))->assertSessionHas('error');
        $this->assertNotNull(Invoice::find($draft->id));
        $this->assertNotNull(CollectivePayment::find($cp->id));
        $this->assertFalse(AuditLog::where('action', 'invoice.batal_draft')->exists());
    }

    public function test_hanya_bendahara(): void
    {
        $inv = $this->invoiceUntuk($this->makeBatch(1, false, 'registered'));
        $this->actingAs($this->makeUserWithRole('tuk'));
        $this->delete(route('bendahara.payments.kolektif.invoice.hapus', $inv))->assertForbidden();
        $this->assertNotNull(Invoice::find($inv->id));
        $this->assertSame(0, JournalEntry::count());
    }
}

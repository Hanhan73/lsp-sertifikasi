<?php

namespace Tests\Feature\Bendahara;

use App\Models\AuditLog;
use App\Models\CollectivePayment;
use App\Models\Invoice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesPraAsesmenFixtures;
use Tests\TestCase;

/** Gabungkan dua invoice kolektif draft (TUK sama) menjadi satu. */
class InvoiceGabungTest extends TestCase
{
    use RefreshDatabase, MakesPraAsesmenFixtures;

    private function invoiceUntuk($batch, int $seq, float $harga, string $status = 'draft'): Invoice
    {
        $a = $batch->first();
        return Invoice::create([
            'invoice_number' => "{$seq}/INV", 'sequence_number' => $seq, 'invoice_year' => 2026,
            'batch_ids' => [$a->collective_batch_id], 'tuk_id' => $a->tuk_id,
            'issued_by' => $this->makeUserWithRole('bendahara')->id, 'issued_at' => now(), 'recipient_name' => 'SMK',
            'items' => [['skema_id' => $a->skema_id, 'skema_name' => 'Skema', 'jumlah' => $batch->count(),
                         'harga_satuan' => $harga, 'subtotal' => $harga * $batch->count()]],
            'total_amount' => $harga * $batch->count(), 'status' => $status,
        ]);
    }

    private function duaBatch(): array
    {
        $skema = $this->makeSkemaWithElemens();
        $tuk   = $this->makeTuk();
        return [$this->makeBatch(3, false, 'registered', $skema, $tuk), $this->makeBatch(2, false, 'registered', $skema, $tuk)];
    }

    public function test_dua_invoice_draft_digabung(): void
    {
        [$b1, $b2] = $this->duaBatch();
        $utama = $this->invoiceUntuk($b1, 1, 250000);
        $lain  = $this->invoiceUntuk($b2, 2, 300000);
        $this->actingAs($this->makeUserWithRole('bendahara'));

        $this->get(route('bendahara.payments.kolektif.detail', $utama))->assertOk()
            ->assertSee('Gabungkan ke invoice ini')->assertSee('2/INV');

        $this->post(route('bendahara.payments.kolektif.invoice.gabung', $utama), ['gabung_id' => $lain->id])
            ->assertRedirect(route('bendahara.payments.kolektif.detail', $utama));

        $utama->refresh();
        $this->assertNull(Invoice::find($lain->id));
        $this->assertEqualsCanonicalizing([$b1->first()->collective_batch_id, $b2->first()->collective_batch_id], $utama->batch_ids);
        $this->assertCount(1, $utama->items);                         // skema sama → satu baris
        $this->assertSame(5, $utama->items[0]['jumlah']);
        $this->assertEquals(250000, $utama->items[0]['harga_satuan']); // harga invoice utama dipakai
        $this->assertEquals(1250000, (float) $utama->total_amount);
        $this->assertTrue(AuditLog::where('action', 'invoice.gabung')->exists());

        // kedua batch kini tercatat sudah ber-invoice
        $this->get(route('bendahara.payments.kolektif.tuk', $utama->tuk_id))->assertOk();
    }

    public function test_ditolak_bila_terkirim_beda_tuk_atau_ada_angsuran(): void
    {
        [$b1, $b2] = $this->duaBatch();
        $utama = $this->invoiceUntuk($b1, 1, 250000);
        $this->actingAs($this->makeUserWithRole('bendahara'));

        $terkirim = $this->invoiceUntuk($b2, 2, 250000, 'sent');
        $this->post(route('bendahara.payments.kolektif.invoice.gabung', $utama), ['gabung_id' => $terkirim->id])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'draft'));
        $terkirim->update(['status' => 'draft']);

        CollectivePayment::create([
            'invoice_id' => $terkirim->id, 'batch_id' => null, 'tuk_id' => $terkirim->tuk_id, 'installment_number' => 1,
            'amount' => 1, 'due_date' => today(), 'status' => 'pending',
        ]);
        $this->post(route('bendahara.payments.kolektif.invoice.gabung', $utama), ['gabung_id' => $terkirim->id])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'angsuran'));
        CollectivePayment::query()->delete();

        $tukLain = $this->invoiceUntuk($this->makeBatch(1, false), 3, 1);
        $this->post(route('bendahara.payments.kolektif.invoice.gabung', $utama), ['gabung_id' => $tukLain->id])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'TUK'));

        $this->assertSame(3, Invoice::count());
        $this->assertCount(1, $utama->fresh()->batch_ids);
    }
}

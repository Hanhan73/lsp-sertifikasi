<?php

namespace Tests\Feature\Bendahara;

use App\Models\Asesmen;
use App\Models\Invoice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesPraAsesmenFixtures;
use Tests\TestCase;

/** Jumlah asesi di invoice kolektif adalah snapshot; bisa disesuaikan dengan peserta batch sekarang. */
class InvoiceSinkronPesertaTest extends TestCase
{
    use RefreshDatabase, MakesPraAsesmenFixtures;

    private function siapkan(string $status = 'draft'): array
    {
        $batch   = $this->makeBatch(5, false);
        $first   = $batch->first();
        $invoice = Invoice::create([
            'invoice_number' => 'INV/SMK', 'sequence_number' => 1, 'invoice_year' => 2026,
            'batch_ids' => [$first->collective_batch_id], 'tuk_id' => $first->tuk_id,
            'issued_by' => $this->makeUserWithRole('bendahara')->id, 'issued_at' => now(), 'recipient_name' => 'SMK',
            'items' => [['skema_id' => $first->skema_id, 'skema_name' => 'Skema X', 'jumlah' => 5, 'harga_satuan' => 250000, 'subtotal' => 1250000]],
            'total_amount' => 1250000, 'status' => $status,
        ]);
        // 2 peserta dikeluarkan dari batch setelah invoice dibuat
        Asesmen::whereIn('id', $batch->take(2)->pluck('id'))->update(['collective_batch_id' => null]);

        return [$invoice, $first];
    }

    public function test_peringatan_dan_sesuaikan_jumlah_peserta(): void
    {
        [$invoice, $first] = $this->siapkan();
        $bendahara = $this->makeUserWithRole('bendahara');

        $this->actingAs($bendahara)->get(route('bendahara.payments.kolektif.detail', $invoice))
            ->assertOk()->assertSee('di invoice <strong>5</strong> orang, peserta sekarang <strong>3</strong> orang', false)
            ->assertSee('Sesuaikan jumlah peserta');

        $this->post(route('bendahara.payments.kolektif.invoice.sinkron-peserta', $invoice))->assertRedirect();

        $invoice->refresh();
        $this->assertSame(3, $invoice->items[0]['jumlah']);
        $this->assertEquals(250000, $invoice->items[0]['harga_satuan']);
        $this->assertEquals(750000, (float) $invoice->total_amount);

        $this->get(route('bendahara.payments.kolektif.detail', $invoice))->assertDontSee('Sesuaikan jumlah peserta');
        // peserta tanpa batch tidak muncul sebagai batch yang bisa ditagih
        $this->get(route('bendahara.payments.kolektif.tuk', $first->tuk_id))->assertOk();
    }

    public function test_invoice_terkirim_tidak_bisa_disesuaikan_langsung(): void
    {
        [$invoice] = $this->siapkan('sent');

        $this->actingAs($this->makeUserWithRole('bendahara'))
            ->get(route('bendahara.payments.kolektif.detail', $invoice))->assertOk()->assertSee('Tarik ke Draft');
        $this->post(route('bendahara.payments.kolektif.invoice.sinkron-peserta', $invoice))->assertForbidden();
        $this->assertSame(5, $invoice->fresh()->items[0]['jumlah']);
    }
}

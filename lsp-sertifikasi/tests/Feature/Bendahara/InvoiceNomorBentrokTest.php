<?php

namespace Tests\Feature\Bendahara;

use App\Models\Invoice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesPraAsesmenFixtures;
use Tests\TestCase;

/**
 * Nomor invoice bisa diedit manual. Nomor otomatis berikutnya tidak boleh bentrok
 * dengan nomor yang sudah dipakai (dulu: error 500 karena invoice_number unique).
 */
class InvoiceNomorBentrokTest extends TestCase
{
    use RefreshDatabase, MakesPraAsesmenFixtures;

    public function test_buat_invoice_kolektif_tidak_500_bila_nomor_berikutnya_sudah_dipakai(): void
    {
        $bendahara = $this->makeUserWithRole('bendahara');
        $this->actingAs($bendahara);

        $batch1 = $this->makeBatch(2, false, 'registered');
        $batch2 = $this->makeBatch(2, false, 'registered');
        $tukId  = $batch1->first()->tuk_id;

        $this->post(route('bendahara.payments.kolektif.invoice.bulk', $tukId), [
            'batch_ids' => [$batch1->first()->collective_batch_id],
        ])->assertSessionHas('success');

        // Bendahara mengedit nomor invoice pertama menjadi nomor yang akan dibuat berikutnya
        $pertama = Invoice::firstOrFail();
        $nomorBerikutnya = Invoice::generateNumber()['invoice_number'];
        $pertama->update(['invoice_number' => $nomorBerikutnya]);

        $a = $batch2->first();
        $this->post(route('bendahara.payments.kolektif.invoice.store'), [
            'batch_ids'      => [$a->collective_batch_id],
            'tuk_id'         => $a->tuk_id,
            'recipient_name' => 'SMK Contoh',
            'items'          => [['skema_id' => $a->skema_id, 'skema_name' => 'Skema', 'jumlah' => 2, 'harga_satuan' => 100000]],
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertSame(2, Invoice::count());
        $this->assertSame(2, Invoice::pluck('invoice_number')->unique()->count());
    }
}

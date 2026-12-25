<?php

namespace Tests\Feature\Bendahara;

use App\Models\CollectivePayment;
use App\Models\HonorPayment;
use App\Models\Invoice;
use App\Models\Payment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesPraAsesmenFixtures;
use Tests\TestCase;

/** Menu bendahara "Invoice & Kwitansi": daftar semua invoice & kwitansi. */
class DokumenKeuanganTest extends TestCase
{
    use RefreshDatabase, MakesPraAsesmenFixtures;

    private function invoice(string $nomor, array $batchIds, int $tukId): Invoice
    {
        return Invoice::create([
            'invoice_number' => $nomor, 'sequence_number' => 1, 'invoice_year' => 2026, 'batch_ids' => $batchIds,
            'tuk_id' => $tukId, 'issued_by' => $this->makeUserWithRole('bendahara')->id, 'issued_at' => now(),
            'recipient_name' => 'Penerima', 'items' => [], 'total_amount' => 1000000, 'status' => 'sent',
        ]);
    }

    public function test_semua_tab_tampil_dan_bisa_dicari(): void
    {
        $bendahara = $this->makeUserWithRole('bendahara');
        $batch = $this->makeBatch(2, false);
        $batchId = $batch->first()->collective_batch_id;
        $inv = $this->invoice('INV/001/2026', [$batchId], $batch->first()->tuk_id);
        $this->invoice('INV/LAIN/2026', ['BATCH-LAIN'], $batch->first()->tuk_id);
        CollectivePayment::create([
            'invoice_id' => $inv->id, 'batch_id' => $batchId, 'tuk_id' => $inv->tuk_id, 'installment_number' => 1,
            'amount' => 400000, 'due_date' => today(), 'status' => 'verified', 'verified_at' => now(),
        ]);

        $mandiri = $this->makeBatch(1, false)->first();
        $mandiri->update(['full_name' => 'Budi Mandiri']);
        Payment::create(['asesmen_id' => $mandiri->id, 'amount' => 500000, 'method' => 'transfer', 'status' => 'verified', 'verified_at' => now()]);

        [, $asesor] = $this->makeAsesorUser();
        HonorPayment::create([
            'asesor_id' => $asesor->id, 'nomor_kwitansi' => 'KW-HONOR-01', 'tanggal_kwitansi' => today(),
            'total' => 300000, 'status' => 'menunggu_pembayaran', 'dibuat_oleh' => $bendahara->id,
        ]);

        $this->actingAs($bendahara);
        $this->get(route('bendahara.dokumen.index'))->assertOk()
            ->assertSee('INV/001/2026')->assertSee(route('bendahara.payments.kolektif.invoice.pdf', $inv));
        $this->get(route('bendahara.dokumen.index', ['q' => 'INV/LAIN']))->assertOk()
            ->assertSee('INV/LAIN/2026')->assertDontSee('INV/001/2026');
        // tab lama diarahkan ke tab gabungan; tombol Kwitansi membuka halaman angsuran
        $this->get(route('bendahara.dokumen.index', ['tab' => 'kwitansi-kolektif']))->assertOk()
            ->assertSee('INV/001/2026')->assertSee('1/1 lunas')
            ->assertSee(route('bendahara.payments.kolektif.angsuran.index', $inv));
        $this->get(route('bendahara.payments.kolektif.angsuran.index', $inv))->assertOk()
            ->assertSee('Riwayat Angsuran')->assertSee('ke-1')
            ->assertSee(route('bendahara.payments.kolektif.invoice.kwitansi', [$inv, 'payment_id' => $inv->collectivePayments()->first()->id, 'versi' => 'berisi']));
        $this->get(route('bendahara.payments.kolektif.detail', $inv))->assertOk()
            ->assertDontSee('Riwayat Angsuran')->assertSee(route('bendahara.payments.kolektif.angsuran.index', $inv));
        $this->get(route('bendahara.dokumen.index', ['tab' => 'individu']))->assertOk()
            ->assertSee('Budi Mandiri')->assertSee('Kwitansi');
        $this->get(route('bendahara.dokumen.index', ['tab' => 'honor', 'tahun' => now()->year]))->assertOk()
            ->assertSee('KW-HONOR-01');
        $this->get(route('bendahara.dashboard'))->assertSee(route('bendahara.dokumen.index'));
    }

    public function test_bisa_diurutkan_per_kolom(): void
    {
        $batch = $this->makeBatch(1, false);
        $tukId = $batch->first()->tuk_id;
        $this->invoice('INV/B-200', ['B1'], $tukId)->update(['total_amount' => 200]);
        $this->invoice('INV/A-900', ['B2'], $tukId)->update(['total_amount' => 900]);
        $this->actingAs($this->makeUserWithRole('bendahara'));

        $this->get(route('bendahara.dokumen.index', ['sort' => 'nomor', 'arah' => 'asc']))->assertOk()
            ->assertSeeInOrder(['INV/A-900', 'INV/B-200']);
        $this->get(route('bendahara.dokumen.index', ['sort' => 'total', 'arah' => 'asc']))->assertOk()
            ->assertSeeInOrder(['INV/B-200', 'INV/A-900']);
        // kolom tak dikenal → urutan bawaan, tidak error
        $this->get(route('bendahara.dokumen.index', ['sort' => 'id; drop', 'arah' => 'x']))->assertOk();
        foreach (['kolektif' => 'tuk', 'individu' => 'nama', 'honor' => 'asesor'] as $tab => $kolom) {
            $this->get(route('bendahara.dokumen.index', ['tab' => $tab, 'sort' => $kolom, 'arah' => 'asc']))->assertOk();
        }
    }

    public function test_kwitansi_kolektif_menolak_angsuran_invoice_lain(): void
    {
        $batch = $this->makeBatch(1, false);
        $tukId = $batch->first()->tuk_id;
        $a = $this->invoice('INV/A', ['B-A'], $tukId);
        $b = $this->invoice('INV/B', ['B-B'], $tukId);
        $cp = CollectivePayment::create([
            'invoice_id' => $b->id, 'batch_id' => 'B-B', 'tuk_id' => $tukId, 'installment_number' => 1,
            'amount' => 1, 'due_date' => today(), 'status' => 'verified',
        ]);

        $this->actingAs($this->makeUserWithRole('bendahara'))
            ->get(route('bendahara.payments.kolektif.invoice.kwitansi', [$a, 'payment_id' => $cp->id]))
            ->assertNotFound();
    }

    public function test_tambah_dan_tolak_angsuran_kembali_ke_halaman_angsuran(): void
    {
        $batch = $this->makeBatch(1, false);
        $inv = $this->invoice('INV/ANG/2026', [$batch->first()->collective_batch_id], $batch->first()->tuk_id);
        $this->actingAs($this->makeUserWithRole('bendahara'));
        $halaman = route('bendahara.payments.kolektif.angsuran.index', $inv);

        $this->post(route('bendahara.payments.kolektif.angsuran.store', $inv), ['amount' => 400000])
            ->assertRedirect($halaman);
        $cp = $inv->collectivePayments()->first();
        $this->assertSame(1, (int) $cp->installment_number);

        $cp->update(['proof_path' => 'bukti/x.jpg']);
        $this->post(route('bendahara.payments.kolektif.angsuran.verify', $cp), ['action' => 'reject', 'notes' => 'buram', 'bukti' => \App\Http\Controllers\Bendahara\BendaharaController::tandaBukti($cp->fresh())])
            ->assertRedirect($halaman);
        $this->assertSame('rejected', $cp->fresh()->status);
        $this->get($halaman)->assertOk()->assertSee('buram')->assertSee('Tambah Angsuran ke-2');
    }

    public function test_hanya_bendahara(): void
    {
        $this->actingAs($this->makeUserWithRole('asesor'))
            ->get(route('bendahara.dokumen.index'))->assertStatus(403);
    }
}

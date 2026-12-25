<?php

namespace Tests\Feature\Bendahara;

use App\Models\ChartOfAccount;
use App\Models\Invoice;
use App\Models\PendapatanLuar;
use App\Models\User;
use Database\Seeders\ChartOfAccountSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\MakesPraAsesmenFixtures;
use Tests\TestCase;

/** Invoice & kwitansi untuk pendapatan luar asesmen. */
class PendapatanLuarInvoiceTest extends TestCase
{
    use RefreshDatabase, MakesPraAsesmenFixtures;

    private User $bendahara;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ChartOfAccountSeeder::class);
        $this->bendahara = $this->makeUserWithRole('bendahara');
        $this->actingAs($this->bendahara);
    }

    private function pendapatan(int $jumlah = 3000000): PendapatanLuar
    {
        Storage::fake('private');
        Storage::disk('private')->put('pendapatan-luar/bukti.png', base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));

        return PendapatanLuar::create([
            'tanggal' => '2026-12-20', 'uraian' => 'Uji kompetensi SMK Harapan', 'jumlah' => $jumlah,
            'coa_id' => ChartOfAccount::where('kode', '4-001')->value('id'),
            'bukti_path' => 'pendapatan-luar/bukti.png', 'bukti_name' => 'bukti.png', 'created_by' => $this->bendahara->id,
        ]);
    }

    private function data(array $timpa = []): array
    {
        return array_merge([
            'invoice_nomor'   => 'PL-001/LSP-KAP/KU.00.01/XII/2026',
            'invoice_tanggal' => '2026-12-18',
            'penerima_nama'   => 'SMK Harapan Bangsa',
            'penerima_alamat' => "Jl. Merdeka 1\nBandung",
            'items'           => [
                ['uraian' => 'Skema Administrasi', 'jumlah' => '5', 'harga_satuan' => '500.000'],
                ['uraian' => 'Skema Sekretaris', 'jumlah' => '2', 'harga_satuan' => '250.000'],
                ['uraian' => '', 'jumlah' => '', 'harga_satuan' => ''], // baris kosong diabaikan
            ],
            'kwitansi_keterangan' => 'Biaya uji kompetensi',
        ], $timpa);
    }

    public function test_isi_data_lalu_unduh_invoice_dan_kwitansi(): void
    {
        $p = $this->pendapatan();

        $this->get(route('bendahara.pendapatan-luar.invoice.edit', $p))->assertOk()
            ->assertSee('Uji kompetensi SMK Harapan')->assertSee($p->saranNomorInvoice());
        $this->get(route('bendahara.pendapatan-luar.invoice.pdf', $p))->assertNotFound();

        $this->put(route('bendahara.pendapatan-luar.invoice.update', $p), $this->data())
            ->assertRedirect(route('bendahara.pendapatan-luar.invoice.edit', $p))->assertSessionHasNoErrors();

        $p->refresh();
        $this->assertTrue($p->punyaInvoice());
        $this->assertCount(2, $p->invoice_items);
        $this->assertSame(['uraian' => 'Skema Administrasi', 'jumlah' => 5, 'harga_satuan' => 500000], $p->invoice_items[0]);

        $invoice = $p->sebagaiInvoice();
        $this->assertFalse($invoice->exists);
        $this->assertSame(0, Invoice::count());
        $this->assertSame(2500000, $invoice->items[0]['subtotal']);

        foreach ([
            route('bendahara.pendapatan-luar.invoice.pdf', $p),
            route('bendahara.pendapatan-luar.invoice.pdf', [$p, 'preview' => 1]),
            route('bendahara.pendapatan-luar.kwitansi.pdf', [$p, 'versi' => 'berisi']),
            route('bendahara.pendapatan-luar.kwitansi.pdf', [$p, 'versi' => 'kosong']),
            route('bendahara.pendapatan-luar.kwitansi.pdf', [$p, 'versi' => 'berisi', 'lampiran' => 1]),
        ] as $url) {
            $r = $this->get($url)->assertOk();
            $this->assertStringStartsWith('%PDF', $r->getContent(), $url);
        }

        $this->get(route('bendahara.pendapatan-luar.index'))->assertOk()
            ->assertSee('PL-001/LSP-KAP/KU.00.01/XII/2026')->assertSee(route('bendahara.pendapatan-luar.invoice.edit', $p));
        $this->get(route('bendahara.dokumen.index', ['tab' => 'pendapatan-luar']))->assertOk()
            ->assertSee('SMK Harapan Bangsa')->assertSee(route('bendahara.pendapatan-luar.kwitansi.pdf', [$p, 'versi' => 'berisi']));

        // Rincian bisa diisi ulang.
        $this->put(route('bendahara.pendapatan-luar.invoice.update', $p), $this->data([
            'items' => [['uraian' => 'Skema Administrasi', 'jumlah' => '6', 'harga_satuan' => '500.000']],
        ]))->assertSessionHasNoErrors();
        $this->assertSame(6, $p->fresh()->invoice_items[0]['jumlah']);
        $this->assertCount(1, $p->fresh()->invoice_items);
    }

    public function test_total_rincian_harus_sama_dengan_jumlah_pendapatan(): void
    {
        $p = $this->pendapatan();

        $this->put(route('bendahara.pendapatan-luar.invoice.update', $p), $this->data([
            'items' => [['uraian' => 'Skema Administrasi', 'jumlah' => '5', 'harga_satuan' => '500.000']],
        ]))->assertSessionHasErrors('items');
        $this->assertNull($p->fresh()->invoice_nomor);

        $this->put(route('bendahara.pendapatan-luar.invoice.update', $p), $this->data(['penerima_nama' => '']))
            ->assertSessionHasErrors('penerima_nama');
    }

    public function test_nomor_tidak_boleh_bentrok(): void
    {
        $a = $this->pendapatan();
        $b = $this->pendapatan();
        $this->put(route('bendahara.pendapatan-luar.invoice.update', $a), $this->data())->assertSessionHasNoErrors();

        $this->put(route('bendahara.pendapatan-luar.invoice.update', $b), $this->data())->assertSessionHasErrors('invoice_nomor');
        // Menyimpan ulang nomor sendiri tetap boleh.
        $this->put(route('bendahara.pendapatan-luar.invoice.update', $a), $this->data())->assertSessionHasNoErrors();

        Invoice::create([
            'invoice_number' => 'INV-KOLEKTIF-9', 'sequence_number' => 9, 'tuk_id' => $this->makeTuk($this->makeUserWithRole('tuk'))->id, 'invoice_year' => 2026, 'batch_ids' => [],
            'issued_by' => $this->bendahara->id, 'issued_at' => now(), 'recipient_name' => 'X', 'items' => [],
            'total_amount' => 1, 'status' => 'draft',
        ]);
        $this->put(route('bendahara.pendapatan-luar.invoice.update', $b), $this->data(['invoice_nomor' => 'INV-KOLEKTIF-9']))
            ->assertSessionHasErrors('invoice_nomor');
    }

    public function test_bukti_bisa_dibuat_di_sistem_tanpa_upload(): void
    {
        Storage::fake('private');
        $baru = [
            'tanggal' => '2026-12-21', 'uraian' => 'Uji kompetensi SMK Maju', 'jumlah' => '3000000',
            'coa_id' => ChartOfAccount::where('kode', '4-001')->value('id'),
        ];

        // Mode upload tanpa file tetap ditolak.
        $this->post(route('bendahara.pendapatan-luar.store'), $baru + ['sumber_bukti' => 'upload'])->assertSessionHasErrors('bukti');
        $this->assertSame(0, PendapatanLuar::count());

        // Mode sistem: tersimpan tanpa file, jurnal dibuat, langsung ke form invoice.
        $r = $this->post(route('bendahara.pendapatan-luar.store'), $baru + ['sumber_bukti' => 'sistem']);
        $p = PendapatanLuar::firstOrFail();
        $r->assertRedirect(route('bendahara.pendapatan-luar.invoice.edit', $p));
        $this->assertNull($p->bukti_path);
        $this->assertTrue(\App\Models\JournalEntry::existsFor(PendapatanLuar::class, $p->id));

        $this->get(route('bendahara.pendapatan-luar.bukti', $p))->assertNotFound();
        $this->get(route('bendahara.pendapatan-luar.index'))->assertOk()->assertSee('Belum ada bukti');
        $this->get(route('bendahara.pendapatan-luar.invoice.edit', $p))->assertOk()
            ->assertSee('Bukti dokumen dibuat di sistem')->assertDontSee('Kwitansi + lampiran bukti');

        $this->put(route('bendahara.pendapatan-luar.invoice.update', $p), $this->data())->assertSessionHasNoErrors();
        $this->get(route('bendahara.pendapatan-luar.bukti', $p))
            ->assertRedirect(route('bendahara.pendapatan-luar.kwitansi.pdf', [$p, 'versi' => 'berisi', 'preview' => 1]));
        $this->get(route('bendahara.pendapatan-luar.kwitansi.pdf', [$p, 'versi' => 'berisi', 'lampiran' => 1]))->assertOk();

        // File tetap bisa diupload belakangan lewat Edit.
        $this->put(route('bendahara.pendapatan-luar.update', $p), [
            'uraian' => $p->uraian, 'bukti' => \Illuminate\Http\UploadedFile::fake()->create('bukti.pdf', 10, 'application/pdf'),
        ])->assertSessionHasNoErrors();
        $this->assertTrue($p->fresh()->punyaFileBukti());
    }

    public function test_hapus_pendapatan_terjurnal_ikut_menghapus_jurnal_invoice_dan_file(): void
    {
        Storage::fake('private');
        $this->post(route('bendahara.pendapatan-luar.store'), [
            'tanggal' => '2026-12-21', 'uraian' => 'Sewa ruang "aula"', 'jumlah' => '3000000', 'sumber_bukti' => 'upload',
            'coa_id' => ChartOfAccount::where('kode', '4-001')->value('id'),
            'bukti' => \Illuminate\Http\UploadedFile::fake()->create('bukti.pdf', 10, 'application/pdf'),
        ])->assertSessionHasNoErrors();
        $p = PendapatanLuar::firstOrFail();
        $this->put(route('bendahara.pendapatan-luar.invoice.update', $p), $this->data())->assertSessionHasNoErrors();

        $entry = \App\Models\JournalEntry::where('ref_type', PendapatanLuar::class)->where('ref_id', $p->id)->firstOrFail();
        $this->assertGreaterThan(0, \App\Models\JournalEntryLine::where('journal_entry_id', $entry->id)->count());
        Storage::disk('private')->assertExists($p->bukti_path);

        // Tombol hapus kini tampil walau sudah terjurnal.
        $this->get(route('bendahara.pendapatan-luar.index'))->assertOk()
            ->assertSee(route('bendahara.pendapatan-luar.destroy', $p))->assertSee('Jurnalnya ikut dihapus');

        $this->delete(route('bendahara.pendapatan-luar.destroy', $p))
            ->assertRedirect(route('bendahara.pendapatan-luar.index'))
            ->assertSessionHas('success', fn ($m) => str_contains($m, $entry->nomor));

        $this->assertNull(PendapatanLuar::find($p->id));
        $this->assertNull(\App\Models\JournalEntry::find($entry->id));
        $this->assertSame(0, \App\Models\JournalEntryLine::where('journal_entry_id', $entry->id)->count());
        Storage::disk('private')->assertMissing($p->bukti_path);
        $this->get(route('bendahara.dokumen.index', ['tab' => 'pendapatan-luar']))->assertOk()->assertDontSee('SMK Harapan Bangsa');

        $log = \App\Models\AuditLog::where('action', 'pendapatan_luar.hapus')->firstOrFail();
        $this->assertSame(3000000, $log->properties['jumlah']);
        $this->assertSame([$entry->nomor], $log->properties['jurnal_dihapus']);
        $this->assertSame('PL-001/LSP-KAP/KU.00.01/XII/2026', $log->properties['invoice_nomor']);
    }

    public function test_hapus_dibatalkan_bila_audit_gagal_dicatat(): void
    {
        $p = $this->pendapatan();
        app(\App\Services\JournalService::class)->jurnalPendapatanLuar($p->load('coa'));
        \App\Models\AuditLog::creating(fn () => throw new \RuntimeException('Audit log sedang tidak bisa ditulis.'));

        $this->delete(route('bendahara.pendapatan-luar.destroy', $p))
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'TIDAK dihapus'));

        $this->assertNotNull(PendapatanLuar::find($p->id));
        $this->assertTrue(\App\Models\JournalEntry::existsFor(PendapatanLuar::class, $p->id));
        Storage::disk('private')->assertExists($p->bukti_path);
    }

    public function test_hanya_bendahara(): void
    {
        $p = $this->pendapatan();
        $this->actingAs($this->makeUserWithRole('asesi'));
        $this->get(route('bendahara.pendapatan-luar.invoice.edit', $p))->assertForbidden();
        $this->put(route('bendahara.pendapatan-luar.invoice.update', $p), $this->data())->assertForbidden();
    }
}

<?php

namespace Tests\Feature\Bendahara;

use App\Models\BiayaOperasional;
use Database\Seeders\ChartOfAccountSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\MakesPraAsesmenFixtures;
use Tests\TestCase;

/** Bukti transaksi biaya operasional boleh gambar (jpg/png) atau PDF. */
class BiayaOperasionalBuktiTest extends TestCase
{
    use RefreshDatabase, MakesPraAsesmenFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->seed(ChartOfAccountSeeder::class);
    }

    private function payload(array $extra = []): array
    {
        return array_merge([
            'tanggal'       => today()->toDateString(),
            'uraian'        => 'Transport rapat',
            'tipe_penerima' => 'manual',
            'nama_penerima' => 'Budi',
            'tarif'         => 150000,
            'jumlah'        => 1,
        ], $extra);
    }

    public function test_bukti_transaksi_pdf_diterima_dan_tampil_sebagai_ikon(): void
    {
        $bendahara = $this->makeUserWithRole('bendahara');

        $this->actingAs($bendahara)->post(route('bendahara.biaya-operasional.store'), $this->payload([
            'bukti_transaksi' => UploadedFile::fake()->create('transfer.pdf', 200, 'application/pdf'),
        ]))->assertRedirect(route('bendahara.biaya-operasional.index'))->assertSessionHasNoErrors();

        $biaya = BiayaOperasional::firstOrFail();
        $this->assertTrue($biaya->bukti_transaksi_is_pdf);
        Storage::disk('public')->assertExists($biaya->bukti_transaksi);

        // Halaman daftar memakai YEAR() (MySQL) sehingga tidak bisa dibuka di SQLite test;
        // thumbnail yang dipakai daftar bendahara/asesor/direktur dirender langsung.
        $this->view('bendahara.biaya-operasional._bukti-thumb', [
            'url' => $biaya->bukti_transaksi_url, 'isPdf' => $biaya->bukti_transaksi_is_pdf, 'title' => 'Bukti',
        ])->assertSee('bi-file-earmark-pdf-fill', false)->assertDontSee('<img', false);

        $this->actingAs($bendahara)->get(route('bendahara.biaya-operasional.edit', $biaya))
            ->assertOk()->assertSee('Lihat PDF');
    }

    public function test_bukti_transaksi_gambar_tetap_diterima(): void
    {
        $this->actingAs($this->makeUserWithRole('bendahara'))
            ->post(route('bendahara.biaya-operasional.store'), $this->payload([
                'bukti_transaksi' => UploadedFile::fake()->image('transfer.jpg'),
            ]))->assertSessionHasNoErrors();

        $this->assertFalse(BiayaOperasional::firstOrFail()->bukti_transaksi_is_pdf);
    }

    public function test_bukti_transaksi_selain_gambar_atau_pdf_ditolak(): void
    {
        $this->actingAs($this->makeUserWithRole('bendahara'))
            ->post(route('bendahara.biaya-operasional.store'), $this->payload([
                'bukti_transaksi' => UploadedFile::fake()->create('transfer.docx', 50,
                    'application/vnd.openxmlformats-officedocument.wordprocessingml.document'),
            ]))->assertSessionHasErrors('bukti_transaksi');

        $this->assertSame(0, BiayaOperasional::count());
    }

    public function test_bukti_kegiatan_tetap_hanya_gambar(): void
    {
        $this->actingAs($this->makeUserWithRole('bendahara'))
            ->post(route('bendahara.biaya-operasional.store'), $this->payload([
                'bukti_kegiatan' => UploadedFile::fake()->create('kegiatan.pdf', 50, 'application/pdf'),
            ]))->assertSessionHasErrors('bukti_kegiatan');
    }

    public function test_bukti_dibuka_lewat_aplikasi_tanpa_storage_link(): void
    {
        $bendahara = $this->makeUserWithRole('bendahara');
        $this->actingAs($bendahara)->post(route('bendahara.biaya-operasional.store'), $this->payload([
            'bukti_transaksi' => UploadedFile::fake()->create('transfer.pdf', 20, 'application/pdf'),
            'bukti_kegiatan'  => UploadedFile::fake()->image('kegiatan.jpg'),
        ]))->assertSessionHasNoErrors();
        $biaya = BiayaOperasional::firstOrFail();

        $this->assertSame(route('biaya-operasional.bukti', [$biaya, 'transaksi']), $biaya->bukti_transaksi_url);
        $this->assertStringNotContainsString('/storage/', $biaya->bukti_kegiatan_url);

        $this->get($biaya->bukti_transaksi_url)->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get($biaya->bukti_kegiatan_url)->assertOk();
        $this->get($biaya->bukti_transaksi_url . '?download=1')->assertOk()->assertDownload();

        $this->actingAs($this->makeUserWithRole('direktur'))->get($biaya->bukti_kegiatan_url)->assertOk();
        $this->actingAs($this->makeUserWithRole('asesi'))->get($biaya->bukti_kegiatan_url)->assertForbidden();

        Storage::disk('public')->delete($biaya->bukti_transaksi);
        $this->actingAs($bendahara)->get($biaya->bukti_transaksi_url)->assertNotFound();
    }
}

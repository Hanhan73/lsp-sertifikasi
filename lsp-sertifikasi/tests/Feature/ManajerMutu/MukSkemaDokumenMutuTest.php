<?php

namespace Tests\Feature\ManajerMutu;

use App\Models\DokumenManajerMutu;
use App\Models\Skema;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\MakesPraAsesmenFixtures;
use Tests\TestCase;

/** MUK terhubung ke skema (tab per skema) & Dokumen Mutu di menu Audit & Surveilans. */
class MukSkemaDokumenMutuTest extends TestCase
{
    use RefreshDatabase, MakesPraAsesmenFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private');
        $this->actingAs($this->makeUserWithRole('manajer_mutu'));
    }

    private function skema(string $nama): Skema
    {
        return Skema::create(['code' => 'SK-' . substr(md5($nama), 0, 6), 'name' => $nama, 'jenis_skema' => 'okupasi', 'fee' => 0, 'is_active' => true]);
    }

    private function tambahMuk(string $nama, ?int $skemaId, string $status = 'berlaku')
    {
        return $this->post(route('manajer-mutu.dokumen.store', 'muk'), array_filter([
            'nama_dokumen' => $nama, 'tanggal_dokumen' => '2026-12-24', 'status' => $status, 'skema_id' => $skemaId,
            'file' => UploadedFile::fake()->create('muk.pdf', 50, 'application/pdf'),
        ]));
    }

    public function test_muk_wajib_skema_dan_tampil_per_tab_skema(): void
    {
        $akuntansi = $this->skema('Teknisi Akuntansi');
        $pajak     = $this->skema('Teknisi Pajak');

        $this->tambahMuk('MUK Tanpa Skema', null)->assertSessionHasErrors('skema_id');
        $this->tambahMuk('MUK Akuntansi', $akuntansi->id)
            ->assertRedirect(route('manajer-mutu.dokumen.index', ['jenis' => 'muk', 'skema' => $akuntansi->id, 'status' => 'berlaku']));
        $this->tambahMuk('MUK Pajak Lama', $pajak->id, 'tidak_berlaku');
        // MUK lama dari sebelum fitur ini: tanpa skema
        DokumenManajerMutu::create(['jenis' => 'muk', 'status' => 'berlaku', 'nama_dokumen' => 'MUK Lama', 'tanggal_dokumen' => '2026-01-01',
            'file_path' => 'x', 'file_name' => 'x.pdf', 'file_mime' => 'application/pdf', 'file_size' => 1]);

        $nama = fn ($harus) => fn ($docs) => $docs->pluck('nama_dokumen')->sort()->values()->all() === collect($harus)->sort()->values()->all();

        $this->get(route('manajer-mutu.dokumen.index', ['muk', 'status' => 'semua']))->assertOk()
            ->assertSee('Semua Skema')->assertSee('Teknisi Akuntansi')->assertSee('Teknisi Pajak')->assertSee('Belum ada skema')
            ->assertViewHas('dokumens', $nama(['MUK Akuntansi', 'MUK Pajak Lama', 'MUK Lama']));
        $this->get(route('manajer-mutu.dokumen.index', ['muk', 'skema' => $akuntansi->id]))
            ->assertViewHas('dokumens', $nama(['MUK Akuntansi']))
            ->assertViewHas('jumlahSkema', fn ($j) => $j[$akuntansi->id] === 1 && $j[$pajak->id] === 1 && $j['tanpa'] === 1 && $j['semua'] === 3);
        $this->get(route('manajer-mutu.dokumen.index', ['muk', 'skema' => $pajak->id, 'status' => 'tidak_berlaku']))
            ->assertViewHas('dokumens', $nama(['MUK Pajak Lama']));
        $this->get(route('manajer-mutu.dokumen.index', ['muk', 'skema' => 'tanpa']))
            ->assertViewHas('dokumens', $nama(['MUK Lama']));
        $this->get(route('manajer-mutu.dokumen.index', ['muk', 'skema' => '99999']))->assertOk()
            ->assertViewHas('skemaTab', 'semua');

        // MUK lama diberi skema lewat edit
        $lama = DokumenManajerMutu::where('nama_dokumen', 'MUK Lama')->first();
        $this->put(route('manajer-mutu.dokumen.update', ['muk', $lama]), [
            'nama_dokumen' => 'MUK Lama', 'tanggal_dokumen' => '2026-01-01', 'status' => 'berlaku', 'skema_id' => $pajak->id,
        ])->assertSessionHasNoErrors();
        $this->assertSame($pajak->id, $lama->fresh()->skema_id);
    }

    public function test_dokumen_mutu_di_audit_surveilans_dengan_status(): void
    {
        $this->post(route('manajer-mutu.dokumen.store', 'dokumen-mutu'), [
            'nama_dokumen' => 'Manual Mutu', 'tanggal_dokumen' => '2026-12-24', 'status' => 'berlaku',
            'skema_id' => 123, 'kategori_id' => 5, // diabaikan untuk jenis ini
            'file' => UploadedFile::fake()->create('manual.pdf', 50, 'application/pdf'),
        ])->assertSessionHasNoErrors()->assertRedirect();

        $dok = DokumenManajerMutu::where('jenis', 'dokumen-mutu')->firstOrFail();
        $this->assertSame('berlaku', $dok->status);
        $this->assertNull($dok->skema_id);
        $this->assertNull($dok->kategori_id);
        $this->assertStringStartsWith('manajer-mutu/dokumen-mutu/', $dok->file_path);

        $html = $this->get(route('manajer-mutu.dokumen.index', 'dokumen-mutu'))->assertOk()
            ->assertSee('Manual Mutu')->assertSee('Audit &amp; Surveilans', false)->assertDontSee('Semua Skema')->getContent();
        // menu Dokumen Mutu berada setelah judul Audit & Surveilans, bukan di Direktori
        $this->assertTrue(strpos($html, 'Audit &amp; Surveilans</span>') < strpos($html, route('manajer-mutu.dokumen.index', 'dokumen-mutu')));

        $this->patch(route('manajer-mutu.dokumen.status', ['dokumen-mutu', $dok]), ['status' => 'tidak_berlaku'])->assertRedirect();
        $this->assertSame('tidak_berlaku', $dok->fresh()->status);
        $this->get(route('manajer-mutu.dashboard'))->assertOk()->assertSee('Dokumen Mutu');
    }
}

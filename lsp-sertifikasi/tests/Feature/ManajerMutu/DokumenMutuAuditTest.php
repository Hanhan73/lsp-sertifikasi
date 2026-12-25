<?php

namespace Tests\Feature\ManajerMutu;

use App\Models\DokumenManajerMutu;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\MakesPraAsesmenFixtures;
use Tests\TestCase;

/** Dokumen Mutu di menu Audit & Surveilans. */
class DokumenMutuAuditTest extends TestCase
{
    use RefreshDatabase, MakesPraAsesmenFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private');
        $this->actingAs($this->makeUserWithRole('manajer_mutu'));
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

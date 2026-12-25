<?php

namespace Tests\Feature\ManajerMutu;

use App\Models\DokumenManajerMutu;
use App\Models\KategoriDokumenMutu;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ImporLegalitasTest extends TestCase
{
    use RefreshDatabase;

    private string $folder;
    private array $daftar;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private');

        $this->daftar = require database_path('data/legalitas-lsp-kap.php');
        $this->folder = storage_path('framework/testing/impor-legalitas-' . uniqid());
        File::ensureDirectoryExists($this->folder);
        foreach ($this->daftar as $d) {
            file_put_contents($this->folder . '/' . $d['file'], "%PDF-1.4\n% uji\n");
        }
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->folder);
        parent::tearDown();
    }

    public function test_manifest_valid(): void
    {
        $this->assertCount(78, $this->daftar);
        $this->assertCount(78, array_unique(array_column($this->daftar, 'file')));
        foreach ($this->daftar as $d) {
            $this->assertArrayHasKey($d['jenis'], DokumenManajerMutu::JENIS, $d['file']);
            $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', $d['tanggal'], $d['file']);
            $this->assertStringEndsWith('.pdf', $d['file']);
            $this->assertDoesNotMatchRegularExpression('/^\d/', $d['file'], 'Nama file masih bernomor: ' . $d['file']);
            $this->assertSame(DokumenManajerMutu::JENIS[$d['jenis']]['punya_kategori'], ! empty($d['kategori']), $d['file']);
        }
    }

    public function test_impor_semua_dokumen_dan_aman_diulang(): void
    {
        KategoriDokumenMutu::create(['nama' => 'legalitas']); // sudah ada, beda huruf

        $this->artisan('smm:impor-legalitas', ['folder' => $this->folder])->assertExitCode(0);

        $this->assertSame(74, DokumenManajerMutu::count(), 'MUK (4) dilewati, diunggah lewat menu MUK');
        $this->assertSame(1, KategoriDokumenMutu::whereRaw('LOWER(nama) = ?', ['legalitas'])->count());
        $this->assertSame(1, KategoriDokumenMutu::count());

        $this->assertSame(0, DokumenManajerMutu::where('jenis', 'muk')->count());

        $akta = DokumenManajerMutu::where('file_name', 'Akta Pendirian PT Kompetensi Administrasi Perkantoran No. 30.pdf')->firstOrFail();
        $this->assertSame('2023-09-29', $akta->tanggal_dokumen->toDateString());
        $this->assertNull($akta->status);
        $this->assertNotNull($akta->kategori_id);
        $this->assertSame('application/pdf', $akta->file_mime);
        Storage::disk('private')->assertExists($akta->file_path);
        $this->assertStringStartsWith('manajer-mutu/dokumen/', $akta->file_path);

        $this->artisan('smm:impor-legalitas', ['folder' => $this->folder])
            ->expectsOutputToContain('0 dokumen baru, 74 sudah ada')
            ->assertExitCode(0);
        $this->assertSame(74, DokumenManajerMutu::count());
    }

    public function test_folder_asli_bernomor_juga_bisa_diimpor(): void
    {
        foreach ($this->daftar as $d) {
            rename($this->folder . '/' . $d['file'], $this->folder . '/' . $d['asli']);
        }

        $this->artisan('smm:impor-legalitas', ['folder' => $this->folder])->assertExitCode(0);

        $this->assertSame(74, DokumenManajerMutu::count());
        $akta = DokumenManajerMutu::where('jenis', 'dokumen')->where('nama_dokumen', 'like', 'Akta Pendirian PT%')->firstOrFail();
        $this->assertSame('Akta Pendirian PT Kompetensi Administrasi Perkantoran No. 30.pdf', $akta->file_name);
    }

    public function test_opsi_jenis_hanya_impor_dokumen_tanpa_butuh_skema(): void
    {
        $this->artisan('smm:impor-legalitas', ['folder' => $this->folder, '--jenis' => 'dokumen'])
            ->expectsOutputToContain('54 dokumen baru')
            ->assertExitCode(0);

        $this->assertSame(54, DokumenManajerMutu::count());
        $this->assertSame(54, DokumenManajerMutu::where('jenis', 'dokumen')->count());

        $this->artisan('smm:impor-legalitas', ['folder' => $this->folder, '--jenis' => 'dokumen,salah'])->assertExitCode(1);
        $this->artisan('smm:impor-legalitas', ['folder' => $this->folder, '--jenis' => 'muk'])->assertExitCode(1);
    }

    public function test_mode_coba_tidak_menyimpan_apa_pun(): void
    {
        $this->artisan('smm:impor-legalitas', ['folder' => $this->folder, '--coba' => true])
            ->expectsOutputToContain('74 dokumen baru')
            ->assertExitCode(0);

        $this->assertSame(0, DokumenManajerMutu::count());
        $this->assertSame(0, KategoriDokumenMutu::count());
        $this->assertEmpty(Storage::disk('private')->allFiles());
    }

    public function test_file_hilang_atau_bukan_pdf_dilaporkan_gagal(): void
    {
        unlink($this->folder . '/' . $this->daftar[0]['file']);
        file_put_contents($this->folder . '/' . $this->daftar[1]['file'], 'bukan pdf');

        $this->artisan('smm:impor-legalitas', ['folder' => $this->folder])
            ->expectsOutputToContain('72 dokumen baru, 0 sudah ada (dilewati), 2 gagal')
            ->assertExitCode(1);
        $this->assertSame(72, DokumenManajerMutu::count());
    }
}

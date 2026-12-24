<?php

namespace Tests\Feature\ManajerMutu;

use App\Models\DokumenManajerMutu;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\MakesPraAsesmenFixtures;
use Tests\TestCase;

class DokumenManajerMutuTest extends TestCase
{
    use RefreshDatabase, MakesPraAsesmenFixtures;

    private User $mutu;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private');
        $this->mutu = $this->makeUserWithRole('manajer_mutu', 'mutu@example.test');
    }

    private function pdf(string $nama = 'prosedur.pdf', int $kb = 100): UploadedFile
    {
        return UploadedFile::fake()->create($nama, $kb, 'application/pdf');
    }

    private function tambah(string $jenis = 'arsip', array $ubah = []): DokumenManajerMutu
    {
        $this->actingAs($this->mutu)->post(route('manajer-mutu.dokumen.store', $jenis), $ubah + [
            'nama_dokumen'    => 'Dokumen A',
            'kategori'        => 'Prosedur',
            'tanggal_dokumen' => '2026-12-24',
            'file'            => $this->pdf(),
        ])->assertRedirect(route('manajer-mutu.dokumen.index', $jenis));

        return DokumenManajerMutu::latest('id')->firstOrFail();
    }

    public function test_login_manajer_mutu_masuk_dashboard(): void
    {
        $this->post(route('login'), ['email' => 'mutu@example.test', 'password' => 'password'])
            ->assertRedirect(route('manajer-mutu.dashboard'));

        $this->get(route('manajer-mutu.dashboard'))->assertOk()
            ->assertSee('Arsip')->assertSee('Pedoman')->assertSee('Dokumen Mutu')->assertSee('Audit Mutu');
    }

    public function test_role_lain_ditolak(): void
    {
        foreach (['admin', 'manajer_sertifikasi', 'direktur', 'bendahara', 'asesor', 'tuk'] as $role) {
            $u = $this->makeUserWithRole($role);
            $this->actingAs($u)->get('/manajer-mutu')->assertForbidden();
            $this->actingAs($u)->get('/manajer-mutu/arsip')->assertForbidden();
        }
        auth()->logout();
        $this->get('/manajer-mutu')->assertRedirect(route('login'));
    }

    public function test_semua_halaman_terbuka(): void
    {
        $this->actingAs($this->mutu);
        foreach (array_keys(DokumenManajerMutu::JENIS) as $jenis) {
            $this->get(route('manajer-mutu.dokumen.index', $jenis))->assertOk()->assertSee('Belum ada dokumen');
        }
        $this->get(route('manajer-mutu.audit-mutu'))->assertOk()->assertSee('Fitur Audit Mutu sedang disiapkan');
        $this->get(route('profile.show'))->assertOk()->assertSee('Manajer Mutu');
        $this->get('/')->assertOk()->assertSee('Dashboard Manajer Mutu');
        $this->get('/manajer-mutu/tidak-ada')->assertNotFound();
    }

    public function test_tambah_edit_hapus(): void
    {
        $dok = $this->tambah('pedoman', ['kategori' => '  Prosedur   Mutu ']);
        $this->assertSame('pedoman', $dok->jenis);
        $this->assertSame('Prosedur Mutu', $dok->kategori);
        $this->assertSame('prosedur.pdf', $dok->file_name);
        $this->assertStringStartsWith('manajer-mutu/pedoman/', $dok->file_path);
        $this->assertSame($this->mutu->id, $dok->uploaded_by);
        Storage::disk('private')->assertExists($dok->file_path);

        $this->get(route('manajer-mutu.dokumen.index', 'pedoman'))->assertOk()
            ->assertSee('24 Desember 2026')->assertSee('data-order="2026-12-24"', false);

        // Edit tanpa ganti file
        $fileLama = $dok->file_path;
        $this->put(route('manajer-mutu.dokumen.update', ['pedoman', $dok]), [
            'nama_dokumen' => 'Dokumen B', 'kategori' => 'prosedur mutu', 'tanggal_dokumen' => '2026-01-02',
        ])->assertRedirect(route('manajer-mutu.dokumen.index', 'pedoman'));
        $dok->refresh();
        $this->assertSame('Dokumen B', $dok->nama_dokumen);
        $this->assertSame('Prosedur Mutu', $dok->kategori, 'kategori beda huruf memakai ejaan yang sudah ada');
        $this->assertSame($fileLama, $dok->file_path);
        Storage::disk('private')->assertExists($fileLama);

        // Edit dengan ganti file
        $this->put(route('manajer-mutu.dokumen.update', ['pedoman', $dok]), [
            'nama_dokumen' => 'Dokumen B', 'kategori' => 'Prosedur Mutu', 'tanggal_dokumen' => '2026-01-02',
            'file' => UploadedFile::fake()->image('foto.png'),
        ])->assertRedirect();
        $dok->refresh();
        $this->assertSame('foto.png', $dok->file_name);
        Storage::disk('private')->assertExists($dok->file_path);
        Storage::disk('private')->assertMissing($fileLama);

        // Hapus
        $path = $dok->file_path;
        $this->delete(route('manajer-mutu.dokumen.destroy', ['pedoman', $dok]))->assertRedirect();
        $this->assertModelMissing($dok);
        Storage::disk('private')->assertMissing($path);
    }

    public function test_jenis_terpisah_dan_jenis_url_harus_cocok(): void
    {
        $dok = $this->tambah('arsip', ['nama_dokumen' => 'Arsip Rahasia Satu']);

        $this->get(route('manajer-mutu.dokumen.index', 'arsip'))->assertSee('Arsip Rahasia Satu');
        $this->get(route('manajer-mutu.dokumen.index', 'pedoman'))->assertDontSee('Arsip Rahasia Satu');
        $this->get(route('manajer-mutu.dokumen.index', 'dokumen_mutu'))->assertDontSee('Arsip Rahasia Satu');

        $this->get(route('manajer-mutu.dokumen.preview', ['pedoman', $dok]))->assertNotFound();
        $this->get(route('manajer-mutu.dokumen.download', ['pedoman', $dok]))->assertNotFound();
        $this->delete(route('manajer-mutu.dokumen.destroy', ['pedoman', $dok]))->assertNotFound();
        $this->put(route('manajer-mutu.dokumen.update', ['pedoman', $dok]), [
            'nama_dokumen' => 'x', 'kategori' => 'x', 'tanggal_dokumen' => '2026-01-01',
        ])->assertNotFound();
        $this->assertModelExists($dok);
    }

    public function test_preview_dan_download(): void
    {
        $pdf = $this->tambah('arsip');
        $res = $this->get(route('manajer-mutu.dokumen.preview', ['arsip', $pdf]))->assertOk();
        $this->assertSame('application/pdf', $res->headers->get('Content-Type'));
        $this->assertStringStartsWith('inline', $res->headers->get('Content-Disposition'));
        $this->assertSame('nosniff', $res->headers->get('X-Content-Type-Options'));

        $res = $this->get(route('manajer-mutu.dokumen.download', ['arsip', $pdf]))->assertOk();
        $this->assertStringStartsWith('attachment', $res->headers->get('Content-Disposition'));

        $docx = $this->tambah('arsip', ['file' => UploadedFile::fake()->create(
            'laporan.docx', 50, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'
        )]);
        $this->assertSame('other', $docx->preview_kind);
        $this->get(route('manajer-mutu.dokumen.preview', ['arsip', $docx]))->assertNotFound();
        $this->get(route('manajer-mutu.dokumen.download', ['arsip', $docx]))->assertOk();

        Storage::disk('private')->delete($pdf->file_path);
        $this->get(route('manajer-mutu.dokumen.download', ['arsip', $pdf]))->assertNotFound();
    }

    public function test_file_terlarang_dan_terlalu_besar_ditolak(): void
    {
        $this->actingAs($this->mutu);
        $data = ['nama_dokumen' => 'X', 'kategori' => 'Y', 'tanggal_dokumen' => '2026-12-24'];

        $this->post(route('manajer-mutu.dokumen.store', 'arsip'), $data + [
            'file' => UploadedFile::fake()->create('skrip.php', 10, 'application/x-php'),
        ])->assertSessionHasErrors('file');

        $this->post(route('manajer-mutu.dokumen.store', 'arsip'), $data + [
            'file' => UploadedFile::fake()->create('palsu.pdf', 10, 'application/x-php'),
        ])->assertSessionHasErrors('file');

        $this->post(route('manajer-mutu.dokumen.store', 'arsip'), $data + [
            'file' => $this->pdf('besar.pdf', 20481),
        ])->assertSessionHasErrors(['file' => 'Ukuran file maksimal 20 MB.']);

        $this->post(route('manajer-mutu.dokumen.store', 'arsip'), $data)
            ->assertSessionHasErrors(['file' => 'File dokumen wajib diunggah.']);

        $this->assertSame(0, DokumenManajerMutu::count());
        $this->assertSame([], Storage::disk('private')->allFiles());
    }

    public function test_dashboard_menghitung_per_jenis(): void
    {
        $this->tambah('arsip');
        $this->tambah('arsip');
        $this->tambah('dokumen_mutu', ['nama_dokumen' => 'Manual Mutu']);

        $this->get(route('manajer-mutu.dashboard'))->assertOk()
            ->assertSee('Manual Mutu')->assertViewHas('jumlah', fn($j) => $j['arsip'] == 2 && $j['dokumen_mutu'] == 1);
    }
}

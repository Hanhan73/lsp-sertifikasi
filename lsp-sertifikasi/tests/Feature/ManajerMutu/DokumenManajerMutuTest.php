<?php

namespace Tests\Feature\ManajerMutu;

use App\Models\DokumenManajerMutu;
use App\Models\KategoriDokumenMutu;
use App\Models\Skema;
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
    private KategoriDokumenMutu $kategori;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private');
        $this->mutu     = $this->makeUserWithRole('manajer_mutu', 'mutu@example.test');
        $this->kategori = KategoriDokumenMutu::create(['nama' => 'Prosedur']);
    }

    private function pdf(string $nama = 'prosedur.pdf', int $kb = 100): UploadedFile
    {
        return UploadedFile::fake()->create($nama, $kb, 'application/pdf');
    }

    private function dataDasar(string $jenis): array
    {
        $info = DokumenManajerMutu::JENIS[$jenis];

        return [
            'nama_dokumen'    => 'Dokumen A',
            'tanggal_dokumen' => '2026-12-24',
            'file'            => $this->pdf(),
        ] + ($info['punya_kategori'] ? ['kategori_id' => $this->kategori->id] : [])
          + ($info['punya_status'] ? ['status' => 'berlaku'] : [])
          + ($info['punya_skema'] ? ['skema_id' => $this->skemaMuk()->id] : []);
    }

    /** Skema untuk MUK; dibuat hanya bila dibutuhkan (test lain memeriksa tabel skemas kosong). */
    private function skemaMuk(string $nama = 'Skema MUK Default'): Skema
    {
        return Skema::firstOrCreate(['name' => $nama], ['code' => 'SK-' . substr(md5($nama), 0, 8), 'jenis_skema' => 'okupasi', 'fee' => 0, 'is_active' => true]);
    }

    private function tambah(string $jenis = 'dokumen', array $ubah = []): DokumenManajerMutu
    {
        $this->actingAs($this->mutu)
            ->post(route('manajer-mutu.dokumen.store', $jenis), $ubah + $this->dataDasar($jenis))
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        return DokumenManajerMutu::latest('id')->firstOrFail();
    }

    public function test_login_manajer_mutu_masuk_dashboard(): void
    {
        $this->post(route('login'), ['email' => 'mutu@example.test', 'password' => 'password'])
            ->assertRedirect(route('manajer-mutu.dashboard'));

        $this->get(route('manajer-mutu.dashboard'))->assertOk()
            ->assertSee('Sistem Manajemen Mutu')
            ->assertSee('Direktori')
            ->assertSee('Dokumen')->assertSee('MUK')->assertSee('TUK')->assertSee('Skema')->assertSee('Pedoman')
            ->assertSee('Audit Mutu Internal')->assertSee('Rekap Surveillance Asesi')
            ->assertSee('Progres Surveillance Asesi');
    }

    public function test_role_lain_ditolak(): void
    {
        foreach (['admin', 'manajer_sertifikasi', 'direktur', 'bendahara', 'asesor', 'tuk', 'asesi'] as $role) {
            $u = $this->makeUserWithRole($role);
            foreach (['/manajer-mutu', '/manajer-mutu/dokumen', '/manajer-mutu/muk', '/manajer-mutu/kategori', '/manajer-mutu/surveilans', '/manajer-mutu/surveilans/export'] as $url) {
                $this->actingAs($u)->get($url)->assertForbidden();
            }
        }
        auth()->logout();
        $this->get('/manajer-mutu')->assertRedirect(route('login'));
    }

    public function test_semua_halaman_terbuka_dan_jenis_lama_404(): void
    {
        $this->actingAs($this->mutu);
        foreach (array_keys(DokumenManajerMutu::JENIS) as $jenis) {
            $this->get(route('manajer-mutu.dokumen.index', $jenis))->assertOk()->assertSee('Belum ada dokumen');
        }
        $this->get(route('manajer-mutu.audit-mutu'))->assertOk()->assertSee('Fitur Audit Mutu Internal sedang disiapkan');
        $this->get(route('manajer-mutu.kategori.index'))->assertOk()->assertSee('Master Kategori');
        $this->get(route('manajer-mutu.surveilans.index'))->assertOk()->assertSee('Rekap Surveillance Asesi');
        $this->get(route('profile.show'))->assertOk()->assertSee('Manajer Mutu');
        $this->get('/')->assertOk()->assertSee('Dashboard Manajer Mutu')->assertSee('Rekap Surveillance');

        foreach (['/manajer-mutu/arsip', '/manajer-mutu/dokumen_mutu', '/manajer-mutu/tidak-ada'] as $url) {
            $this->get($url)->assertNotFound();
        }
    }

    /** Kelima direktori: tambah, preview, download, edit (dengan & tanpa ganti file), hapus. */
    public function test_crud_kelima_direktori(): void
    {
        foreach (array_keys(DokumenManajerMutu::JENIS) as $jenis) {
            $dok = $this->tambah($jenis, ['nama_dokumen' => "Dok {$jenis}"]);
            $this->assertSame($jenis, $dok->jenis);
            $this->assertSame('prosedur.pdf', $dok->file_name);
            $this->assertStringStartsWith("manajer-mutu/{$jenis}/", $dok->file_path);
            $this->assertSame($this->mutu->id, $dok->uploaded_by);
            Storage::disk('private')->assertExists($dok->file_path);

            $this->get(route('manajer-mutu.dokumen.index', $jenis))->assertOk()
                ->assertSee("Dok {$jenis}")
                ->assertSee('24 Desember 2026')->assertSee('data-order="2026-12-24"', false)
                ->assertSee('btn-modal-maximize', false)->assertSee('id="modalPratinjauPenuh"', false); // tombol perbesar global

            $res = $this->get(route('manajer-mutu.dokumen.preview', [$jenis, $dok]))->assertOk();
            $this->assertSame('application/pdf', $res->headers->get('Content-Type'));
            $this->assertStringStartsWith('inline', $res->headers->get('Content-Disposition'));
            $this->assertSame('nosniff', $res->headers->get('X-Content-Type-Options'));
            $res = $this->get(route('manajer-mutu.dokumen.download', [$jenis, $dok]))->assertOk();
            $this->assertStringStartsWith('attachment', $res->headers->get('Content-Disposition'));

            // Edit tanpa ganti file
            $fileLama = $dok->file_path;
            $data = $this->dataDasar($jenis);
            unset($data['file']);
            $this->put(route('manajer-mutu.dokumen.update', [$jenis, $dok]), ['nama_dokumen' => 'Diubah'] + $data)
                ->assertSessionHasNoErrors()->assertRedirect();
            $dok->refresh();
            $this->assertSame('Diubah', $dok->nama_dokumen);
            $this->assertSame($fileLama, $dok->file_path);

            // Edit dengan ganti file
            $this->put(route('manajer-mutu.dokumen.update', [$jenis, $dok]), ['file' => UploadedFile::fake()->image('foto.png')] + $data)
                ->assertSessionHasNoErrors();
            $dok->refresh();
            $this->assertSame('foto.png', $dok->file_name);
            Storage::disk('private')->assertExists($dok->file_path);
            Storage::disk('private')->assertMissing($fileLama);

            // Hapus
            $path = $dok->file_path;
            $this->delete(route('manajer-mutu.dokumen.destroy', [$jenis, $dok]))->assertRedirect();
            $this->assertModelMissing($dok);
            Storage::disk('private')->assertMissing($path);
        }
    }

    public function test_status_default_berlaku_dan_jenis_tanpa_status_tidak_menyimpan_status(): void
    {
        foreach (['muk', 'skema', 'pedoman'] as $jenis) {
            $data = $this->dataDasar($jenis);
            unset($data['status']);
            $this->actingAs($this->mutu)->post(route('manajer-mutu.dokumen.store', $jenis), $data)
                ->assertSessionHasErrors(['status' => 'Status wajib dipilih.']);

            $html = $this->get(route('manajer-mutu.dokumen.index', $jenis))->assertOk()->getContent();
            $this->assertMatchesRegularExpression('/id="inputStatus_berlaku"[^>]*checked/', $html, 'form tambah default Berlaku');
            $this->assertDoesNotMatchRegularExpression('/id="inputStatus_tidak_berlaku"[^>]*checked/', $html);
        }

        // Dokumen & TUK: input status dari luar diabaikan.
        $dok = $this->tambah('dokumen', ['status' => 'tidak_berlaku']);
        $tuk = $this->tambah('tuk', ['status' => 'berlaku', 'kategori_id' => $this->kategori->id]);
        $this->assertNull($dok->status);
        $this->assertNull($tuk->status);
        $this->assertNull($tuk->kategori_id, 'TUK tidak punya kategori');
        $this->assertSame($this->kategori->id, $dok->kategori_id);

        // Ubah status cepat tidak tersedia untuk jenis tanpa status.
        $this->patch(route('manajer-mutu.dokumen.status', ['dokumen', $dok]), ['status' => 'berlaku'])->assertNotFound();
    }

    public function test_tab_status_memfilter_dan_ubah_status_cepat(): void
    {
        $a = $this->tambah('skema', ['nama_dokumen' => 'Skema Aktif Satu']);
        $b = $this->tambah('skema', ['nama_dokumen' => 'Skema Lama Dua', 'status' => 'tidak_berlaku']);

        $isi = fn(array $nama) => fn($dokumens) => $dokumens->pluck('nama_dokumen')->sort()->values()->all() === $nama;

        // Default tab = Berlaku
        $this->get(route('manajer-mutu.dokumen.index', 'skema'))->assertOk()
            ->assertViewHas('tab', 'berlaku')
            ->assertViewHas('dokumens', $isi(['Skema Aktif Satu']))
            ->assertViewHas('jumlahTab', ['berlaku' => 1, 'tidak_berlaku' => 1, 'semua' => 2]);
        $this->get(route('manajer-mutu.dokumen.index', ['skema', 'status' => 'tidak_berlaku']))
            ->assertViewHas('dokumens', $isi(['Skema Lama Dua']));
        $this->get(route('manajer-mutu.dokumen.index', ['skema', 'status' => 'semua']))
            ->assertViewHas('dokumens', $isi(['Skema Aktif Satu', 'Skema Lama Dua']))
            ->assertSee('bg-success"><i class="bi bi-check-circle me-1"></i>Berlaku', false)
            ->assertSee('bg-secondary"><i class="bi bi-slash-circle me-1"></i>Tidak Berlaku', false);

        $this->patch(route('manajer-mutu.dokumen.status', ['skema', $a]), ['status' => 'tidak_berlaku'])->assertRedirect();
        $this->assertSame('tidak_berlaku', $a->fresh()->status);
        $this->patch(route('manajer-mutu.dokumen.status', ['skema', $a]), ['status' => 'aneh'])->assertSessionHasErrors('status');
        $this->patch(route('manajer-mutu.dokumen.status', ['pedoman', $a]), ['status' => 'berlaku'])->assertNotFound();

        // Status direktori skema tidak menyentuh master skemas.
        $this->assertSame(0, Skema::count());
    }

    public function test_jenis_url_harus_cocok(): void
    {
        $dok = $this->tambah('dokumen', ['nama_dokumen' => 'Dokumen Rahasia Satu']);

        $this->get(route('manajer-mutu.dokumen.index', 'dokumen'))->assertSee('Dokumen Rahasia Satu');
        $this->get(route('manajer-mutu.dokumen.index', ['pedoman', 'status' => 'semua']))->assertDontSee('Dokumen Rahasia Satu');

        $this->get(route('manajer-mutu.dokumen.preview', ['pedoman', $dok]))->assertNotFound();
        $this->get(route('manajer-mutu.dokumen.download', ['pedoman', $dok]))->assertNotFound();
        $this->delete(route('manajer-mutu.dokumen.destroy', ['pedoman', $dok]))->assertNotFound();
        $this->put(route('manajer-mutu.dokumen.update', ['pedoman', $dok]), [
            'nama_dokumen' => 'x', 'status' => 'berlaku', 'tanggal_dokumen' => '2026-01-01',
        ])->assertNotFound();
        $this->assertModelExists($dok);
    }

    public function test_dokumen_wajib_kategori_dan_filter_kategori(): void
    {
        $lain = KategoriDokumenMutu::create(['nama' => 'Formulir']);
        $data = $this->dataDasar('dokumen');

        $this->actingAs($this->mutu)->post(route('manajer-mutu.dokumen.store', 'dokumen'), ['kategori_id' => null] + $data)
            ->assertSessionHasErrors(['kategori_id' => 'Kategori wajib dipilih.']);
        $this->post(route('manajer-mutu.dokumen.store', 'dokumen'), ['kategori_id' => 99999] + $data)
            ->assertSessionHasErrors('kategori_id');

        $this->tambah('dokumen', ['nama_dokumen' => 'Pakai Prosedur']);
        $this->tambah('dokumen', ['nama_dokumen' => 'Pakai Formulir', 'kategori_id' => $lain->id]);

        $this->get(route('manajer-mutu.dokumen.index', ['dokumen', 'kategori_id' => $lain->id]))
            ->assertSee('Pakai Formulir')->assertDontSee('Pakai Prosedur');
        $this->get(route('manajer-mutu.dokumen.index', ['dokumen', 'q' => 'formulir']))
            ->assertSee('Pakai Formulir')->assertDontSee('Pakai Prosedur');
    }

    public function test_master_kosong_menampilkan_pesan(): void
    {
        $this->kategori->delete();
        $this->actingAs($this->mutu)->get(route('manajer-mutu.dokumen.index', 'dokumen'))->assertOk()
            ->assertSee('Master kategori masih kosong')
            ->assertSee(route('manajer-mutu.kategori.index'));
    }

    public function test_preview_office_dan_file_hilang(): void
    {
        $docx = $this->tambah('dokumen', ['file' => UploadedFile::fake()->create(
            'laporan.docx', 50, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'
        )]);
        $this->assertSame('other', $docx->preview_kind);
        $this->assertStringEndsWith('.docx', $docx->file_path);
        $this->get(route('manajer-mutu.dokumen.preview', ['dokumen', $docx]))->assertNotFound();
        $this->get(route('manajer-mutu.dokumen.download', ['dokumen', $docx]))->assertOk();

        Storage::disk('private')->delete($docx->file_path);
        $this->get(route('manajer-mutu.dokumen.download', ['dokumen', $docx]))->assertNotFound()
            ->assertSee('File dokumen tidak ditemukan');
    }

    public function test_file_terlarang_dan_terlalu_besar_ditolak(): void
    {
        $this->actingAs($this->mutu);
        $data = ['nama_dokumen' => 'X', 'kategori_id' => $this->kategori->id, 'tanggal_dokumen' => '2026-12-24'];

        $this->post(route('manajer-mutu.dokumen.store', 'dokumen'), $data + [
            'file' => UploadedFile::fake()->create('skrip.php', 10, 'application/x-php'),
        ])->assertSessionHasErrors('file');

        $this->post(route('manajer-mutu.dokumen.store', 'dokumen'), $data + [
            'file' => UploadedFile::fake()->create('palsu.pdf', 10, 'application/x-php'),
        ])->assertSessionHasErrors('file');

        $this->post(route('manajer-mutu.dokumen.store', 'dokumen'), $data + [
            'file' => $this->pdf('besar.pdf', 20481),
        ])->assertSessionHasErrors(['file' => 'Ukuran file maksimal 20 MB.']);

        $this->post(route('manajer-mutu.dokumen.store', 'dokumen'), $data)
            ->assertSessionHasErrors(['file' => 'File dokumen wajib diunggah.']);

        $this->assertSame(0, DokumenManajerMutu::count());
        $this->assertSame([], Storage::disk('private')->allFiles());
    }

    public function test_dashboard_menghitung_per_direktori(): void
    {
        $this->tambah('dokumen');
        $this->tambah('dokumen', ['nama_dokumen' => 'Manual Mutu']);
        $this->tambah('pedoman');
        $this->tambah('pedoman', ['status' => 'tidak_berlaku']);
        $this->tambah('tuk');

        $this->get(route('manajer-mutu.dashboard'))->assertOk()
            ->assertSee('Manual Mutu')
            ->assertViewHas('jumlah', fn($j) => $j['dokumen'] == 2 && $j['pedoman'] == 2 && $j['tuk'] == 1)
            ->assertViewHas('berlaku', fn($b) => $b['pedoman'] == 1 && !isset($b['dokumen']))
            ->assertSee('berlaku dari 2 dokumen');
    }
}

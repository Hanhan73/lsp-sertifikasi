<?php

namespace Tests\Feature\ManajerMutu;

use App\Models\DokumenManajerMutu;
use App\Models\KategoriDokumenMutu;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesPraAsesmenFixtures;
use Tests\TestCase;

class KategoriDokumenMutuTest extends TestCase
{
    use RefreshDatabase, MakesPraAsesmenFixtures;

    private User $mutu;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mutu = $this->makeUserWithRole('manajer_mutu');
        $this->actingAs($this->mutu);
    }

    public function test_tambah_kategori_dirapikan_dan_kembar_ditolak(): void
    {
        $this->post(route('manajer-mutu.kategori.store'), ['nama' => '  Prosedur   Mutu '])
            ->assertSessionHasNoErrors()->assertRedirect(route('manajer-mutu.kategori.index'));
        $this->assertSame(['Prosedur Mutu'], KategoriDokumenMutu::pluck('nama')->all());

        $this->post(route('manajer-mutu.kategori.store'), ['nama' => 'PROSEDUR mutu'])
            ->assertSessionHasErrors(['nama' => 'Kategori "Prosedur Mutu" sudah ada.']);
        $this->post(route('manajer-mutu.kategori.store'), ['nama' => '   '])
            ->assertSessionHasErrors(['nama' => 'Nama kategori wajib diisi.']);
        $this->assertSame(1, KategoriDokumenMutu::count());
    }

    public function test_ubah_nama_dan_kembar_saat_ubah(): void
    {
        $a = KategoriDokumenMutu::create(['nama' => 'Formulir']);
        $b = KategoriDokumenMutu::create(['nama' => 'Instruksi Kerja']);

        // Ganti huruf besar/kecil namanya sendiri boleh.
        $this->put(route('manajer-mutu.kategori.update', $a), ['nama' => 'FORMULIR'])->assertSessionHasNoErrors();
        $this->assertSame('FORMULIR', $a->fresh()->nama);

        $this->put(route('manajer-mutu.kategori.update', $b), ['nama' => 'formulir'])->assertSessionHasErrors('nama');
        $this->assertSame('Instruksi Kerja', $b->fresh()->nama);
    }

    public function test_kategori_dipakai_tidak_bisa_dihapus(): void
    {
        $dipakai = KategoriDokumenMutu::create(['nama' => 'Manual']);
        $kosong  = KategoriDokumenMutu::create(['nama' => 'Kosong']);
        foreach ([1, 2] as $i) {
            DokumenManajerMutu::create([
                'jenis' => 'dokumen', 'nama_dokumen' => "D{$i}", 'kategori_id' => $dipakai->id, 'tanggal_dokumen' => '2026-12-01',
                'file_path' => "manajer-mutu/dokumen/x{$i}.pdf", 'file_name' => 'x.pdf', 'file_mime' => 'application/pdf', 'file_size' => 1,
            ]);
        }

        $this->get(route('manajer-mutu.kategori.index'))->assertOk()
            ->assertViewHas('kategoris', fn($k) => $k->firstWhere('id', $dipakai->id)->dokumens_count === 2);

        $this->delete(route('manajer-mutu.kategori.destroy', $dipakai))
            ->assertRedirect()
            ->assertSessionHas('error', 'Kategori "Manual" tidak bisa dihapus karena masih dipakai 2 dokumen. Pindahkan dokumen tersebut ke kategori lain terlebih dahulu.');
        $this->assertModelExists($dipakai);

        $this->delete(route('manajer-mutu.kategori.destroy', $kosong))->assertSessionHas('success');
        $this->assertModelMissing($kosong);
    }

    public function test_role_lain_tidak_bisa_mengelola_kategori(): void
    {
        $k = KategoriDokumenMutu::create(['nama' => 'Manual']);
        $admin = $this->makeAdmin();
        $this->actingAs($admin)->post(route('manajer-mutu.kategori.store'), ['nama' => 'X'])->assertForbidden();
        $this->actingAs($admin)->delete(route('manajer-mutu.kategori.destroy', $k))->assertForbidden();
        $this->assertSame(1, KategoriDokumenMutu::count());
    }
}

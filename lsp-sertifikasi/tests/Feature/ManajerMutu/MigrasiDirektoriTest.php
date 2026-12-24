<?php

namespace Tests\Feature\ManajerMutu;

use App\Models\DokumenManajerMutu;
use App\Models\KategoriDokumenMutu;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\MakesPraAsesmenFixtures;
use Tests\TestCase;

/**
 * Migration 2026_12_25: data lama (arsip, pedoman, dokumen_mutu) pindah ke direktori baru.
 * Skema dikembalikan dulu ke bentuk lama lewat down(), diisi data lama, lalu up() dijalankan lagi.
 */
class MigrasiDirektoriTest extends TestCase
{
    use RefreshDatabase, MakesPraAsesmenFixtures;

    private function migrasi(string $nama)
    {
        return require database_path("migrations/{$nama}.php");
    }

    private function rombak()
    {
        return $this->migrasi('2026_12_25_090100_rombak_direktori_dokumen_manajer_mutu');
    }

    private function master()
    {
        return $this->migrasi('2026_12_25_090000_create_kategori_dokumen_mutu_table');
    }

    private function barisLama(string $jenis, string $kategori, string $nama): int
    {
        $path = "manajer-mutu/{$jenis}/" . md5($nama) . '.pdf';
        Storage::disk('private')->put($path, '%PDF-1.4 isi');

        return DB::table('dokumen_manajer_mutu')->insertGetId([
            'jenis' => $jenis, 'nama_dokumen' => $nama, 'kategori' => $kategori, 'tanggal_dokumen' => '2026-12-01',
            'file_path' => $path, 'file_name' => "{$nama}.pdf", 'file_mime' => 'application/pdf', 'file_size' => 12,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_data_lama_pindah_dan_file_tetap_bisa_dibuka(): void
    {
        Storage::fake('private');
        $this->rombak()->down();
        $this->master()->down();
        $this->assertFalse(Schema::hasColumn('dokumen_manajer_mutu', 'status'));

        $arsip   = $this->barisLama('arsip', 'Prosedur', 'Arsip 1');
        $mutu1   = $this->barisLama('dokumen_mutu', ' prosedur  ', 'Mutu 1');
        $mutu2   = $this->barisLama('dokumen_mutu', 'prosedur', 'Mutu 2');
        $mutu3   = $this->barisLama('dokumen_mutu', 'Formulir', 'Mutu 3');
        $pedoman = $this->barisLama('pedoman', 'Panduan', 'Pedoman 1');
        $pathArsip = DB::table('dokumen_manajer_mutu')->where('id', $arsip)->value('file_path');

        $this->master()->up();
        $this->rombak()->up();

        // Kategori digabung (beda huruf/spasi), ejaan terbanyak dipakai; kategori pedoman tidak masuk master.
        $this->assertSame(['Formulir', 'prosedur'], KategoriDokumenMutu::orderBy('nama')->pluck('nama')->all());
        $prosedur = KategoriDokumenMutu::where('nama', 'prosedur')->value('id');

        $docs = DokumenManajerMutu::all()->keyBy('id');
        foreach ([$arsip, $mutu1, $mutu2] as $id) {
            $this->assertSame('dokumen', $docs[$id]->jenis);
            $this->assertSame($prosedur, $docs[$id]->kategori_id);
            $this->assertNull($docs[$id]->status);
        }
        $this->assertSame('Formulir', $docs[$mutu3]->kategoriMaster->nama);
        $this->assertSame('pedoman', $docs[$pedoman]->jenis);
        $this->assertSame('berlaku', $docs[$pedoman]->status);
        $this->assertNull($docs[$pedoman]->kategori_id);

        // file_path tidak diubah, file lama tetap bisa dibuka lewat jenis baru.
        $this->assertSame($pathArsip, $docs[$arsip]->file_path);
        $mutu = $this->makeUserWithRole('manajer_mutu');
        $this->actingAs($mutu)->get(route('manajer-mutu.dokumen.preview', ['dokumen', $arsip]))->assertOk();
        $this->actingAs($mutu)->get(route('manajer-mutu.dokumen.download', ['pedoman', $pedoman]))->assertOk();
        $this->actingAs($mutu)->get(route('manajer-mutu.dokumen.index', 'pedoman'))->assertOk()->assertSee('Pedoman 1');
    }

    public function test_down_tidak_menghilangkan_dokumen(): void
    {
        Storage::fake('private');
        $kat = KategoriDokumenMutu::create(['nama' => 'Manual']);
        $buat = fn($jenis, $status = null, $kategoriId = null) => DokumenManajerMutu::create([
            'jenis' => $jenis, 'status' => $status, 'kategori_id' => $kategoriId, 'nama_dokumen' => "Dok {$jenis}",
            'tanggal_dokumen' => '2026-12-01', 'file_path' => "manajer-mutu/{$jenis}/a.pdf", 'file_name' => 'a.pdf',
            'file_mime' => 'application/pdf', 'file_size' => 1,
        ])->id;
        $dok = $buat('dokumen', null, $kat->id);
        $muk = $buat('muk', 'berlaku');
        $tuk = $buat('tuk');

        $this->rombak()->down();
        $this->master()->down();

        $rows = DB::table('dokumen_manajer_mutu')->get()->keyBy('id');
        $this->assertCount(3, $rows);
        $this->assertSame('dokumen_mutu', $rows[$dok]->jenis);
        $this->assertSame('Manual', $rows[$dok]->kategori, 'nama kategori ditulis balik ke kolom teks');
        $this->assertSame('muk', $rows[$muk]->jenis);
        $this->assertSame('Tanpa Kategori', $rows[$tuk]->kategori);
        $this->assertFalse(Schema::hasTable('kategori_dokumen_mutu'));

        // Naik lagi tetap jalan.
        $this->master()->up();
        $this->rombak()->up();
        $this->assertSame('dokumen', DB::table('dokumen_manajer_mutu')->where('id', $dok)->value('jenis'));
        $this->assertSame('Manual', KategoriDokumenMutu::find(DB::table('dokumen_manajer_mutu')->where('id', $dok)->value('kategori_id'))->nama);
    }
}

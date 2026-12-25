<?php

namespace Tests\Feature\ManajerMutu;

use App\Models\DokumenManajerMutu;
use App\Models\MukFolder;
use App\Models\MukSkema;
use App\Models\MukTahun;
use App\Models\Skema;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\MakesPraAsesmenFixtures;
use Tests\TestCase;
use ZipArchive;

/** Direktori MUK: Tahun → Skema → Folder → File, upload manual, Impor ZIP, command, migrasi MUK lama. */
class MukTest extends TestCase
{
    use RefreshDatabase, MakesPraAsesmenFixtures;

    private User $mutu;
    private string $tmp;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private');
        $this->mutu = $this->makeUserWithRole('manajer_mutu');
        $this->actingAs($this->mutu);
        $this->tmp = storage_path('framework/testing/muk-' . uniqid());
        File::ensureDirectoryExists($this->tmp);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->tmp);
        parent::tearDown();
    }

    private function tahun(int $tahun = 2026, string $status = 'berlaku'): MukTahun
    {
        return MukTahun::create(['tahun' => $tahun, 'status' => $status]);
    }

    private function folder(string $skema = 'Staf Administrasi', string $folder = 'Metode Portofolio', ?MukTahun $tahun = null): MukFolder
    {
        $tahun ??= MukTahun::firstOrCreate(['tahun' => 2026], ['status' => 'berlaku']);
        $s = MukSkema::firstOrCreate(['muk_tahun_id' => $tahun->id, 'nama' => $skema]);
        return MukFolder::create(['muk_skema_id' => $s->id, 'nama' => $folder]);
    }

    private function pdf(string $nama): UploadedFile
    {
        return UploadedFile::fake()->create($nama, 20, 'application/pdf');
    }

    private function isiDocx(): string
    {
        $p = $this->tmp . '/isi.docx';
        $z = new ZipArchive();
        $z->open($p, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $z->addFromString('[Content_Types].xml', '<Types/>');
        $z->addFromString('word/document.xml', '<w:document/>');
        $z->close();
        return file_get_contents($p);
    }

    private function isiPng(): string
    {
        $img = imagecreatetruecolor(2, 2);
        ob_start();
        imagepng($img);
        return (string) ob_get_clean();
    }

    /** ZIP contoh seperti folder "MUK Skema 2026" asli, plus file yang harus dilewati. */
    private function zipContoh(): string
    {
        $pdf = "%PDF-1.4\n% uji\n";
        $isi = [
            'MUK 2026/Staf Administrasi/Metode Portofolio/02 FR.APL 01 Permohonan.docx' => $this->isiDocx(),
            'MUK 2026/Staf Administrasi/Metode Portofolio/03 FR.APL 02 Asesmen.pdf'     => $pdf,
            'MUK 2026/Staf Administrasi/Metode Portofolio/Bukti/foto.png'               => $this->isiPng(),
            'MUK 2026/Staf Administrasi/Metode Portofolio/virus.exe'                    => 'MZ',
            'MUK 2026/Staf Administrasi/Metode Portofolio/palsu.pdf'                    => 'bukan pdf',
            'MUK 2026/Staf Administrasi/Metode Portofolio/~$sementara.docx'             => 'x',
            'MUK 2026/Staf Administrasi/Panduan.pdf'                                    => $pdf,
            'MUK 2026/Office Manager/Metode Terstruktur/10 FR.IA 01 Ceklis.pdf'         => $pdf,
            'MUK 2026/Contoh Output TPD/Staf Administrasi/01 Buku Agenda.pdf'           => $pdf,
            'MUK 2026/catatan.pdf'                                                      => $pdf,
            'MUK 2026/.DS_Store'                                                        => 'x',
            '__MACOSX/MUK 2026/._Panduan.pdf'                                           => 'x',
        ];
        $path = $this->tmp . '/muk.zip';
        $z = new ZipArchive();
        $z->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        foreach ($isi as $nama => $data) {
            $z->addFromString($nama, $data);
        }
        $z->close();
        return $path;
    }

    private function hitung(MukTahun $tahun, string $skema, string $folder): int
    {
        return DokumenManajerMutu::whereHas('mukFolder', fn ($f) => $f->where('nama', $folder)
            ->whereHas('skema', fn ($s) => $s->where('nama', $skema)->where('muk_tahun_id', $tahun->id)))->count();
    }

    public function test_tahun_skema_folder_crud_dan_penjaga_hapus(): void
    {
        $this->get(route('manajer-mutu.muk.index'))->assertOk()->assertSee('Belum ada MUK');

        $this->post(route('manajer-mutu.muk.tahun.store'), ['tahun' => 2026, 'status' => 'berlaku'])->assertSessionHasNoErrors();
        $this->post(route('manajer-mutu.muk.tahun.store'), ['tahun' => 2026, 'status' => 'berlaku'])->assertSessionHasErrors(['tahun' => 'Tahun ini sudah ada.']);
        $tahun = MukTahun::firstOrFail();

        $this->post(route('manajer-mutu.muk.skema.store', $tahun), ['nama' => '  Staf   Administrasi '])->assertSessionHasNoErrors();
        $this->post(route('manajer-mutu.muk.skema.store', $tahun), ['nama' => 'staf administrasi'])->assertSessionHasErrors(['nama' => 'Skema dengan nama ini sudah ada.']);
        $this->post(route('manajer-mutu.muk.skema.store', $tahun), ['nama' => 'A/B'])->assertSessionHasErrors('nama');
        $skema = MukSkema::firstOrFail();
        $this->assertSame('Staf Administrasi', $skema->nama);

        // Skema boleh sama di tahun lain
        $t2027 = $this->tahun(2027);
        $this->post(route('manajer-mutu.muk.skema.store', $t2027), ['nama' => 'Staf Administrasi'])->assertSessionHasNoErrors();

        $this->post(route('manajer-mutu.muk.folder.store', $skema), ['nama' => 'Metode Portofolio'])
            ->assertRedirect(route('manajer-mutu.muk.index', ['tahun' => $tahun->id, 'skema' => $skema->id, 'folder' => MukFolder::max('id')]));
        $this->post(route('manajer-mutu.muk.folder.store', $skema), ['nama' => 'METODE PORTOFOLIO'])->assertSessionHasErrors('nama');
        $folder = MukFolder::firstOrFail();

        $this->put(route('manajer-mutu.muk.folder.update', $folder), ['nama' => 'Dokumen Pendukung'])->assertSessionHasNoErrors();
        $this->put(route('manajer-mutu.muk.skema.update', $skema), ['nama' => 'Junior Secretary'])->assertSessionHasNoErrors();
        $this->put(route('manajer-mutu.muk.tahun.update', $tahun), ['tahun' => 2026, 'status' => 'tidak_berlaku'])->assertSessionHasNoErrors();
        $this->assertSame('tidak_berlaku', $tahun->fresh()->status);

        $this->get(route('manajer-mutu.muk.index', ['tahun' => $tahun->id]))->assertOk()
            ->assertSee('Junior Secretary')->assertSee('Dokumen Pendukung')->assertSee('Tidak Berlaku');
        // Default membuka tahun yang Berlaku
        $this->get(route('manajer-mutu.muk.index'))->assertViewHas('tahun', fn ($t) => $t->tahun === 2027);

        // Penjaga hapus: tahun berisi skema, folder/skema berisi file
        $this->post(route('manajer-mutu.muk.file.store', $folder), ['files' => [$this->pdf('a.pdf')]]);
        $this->delete(route('manajer-mutu.muk.tahun.destroy', $tahun))->assertSessionHas('error');
        $this->delete(route('manajer-mutu.muk.folder.destroy', $folder))->assertSessionHas('error');
        $this->delete(route('manajer-mutu.muk.skema.destroy', $skema))->assertSessionHas('error');
        $this->assertModelExists($folder);

        $this->delete(route('manajer-mutu.muk.file.destroy', DokumenManajerMutu::firstOrFail()))->assertSessionHas('success');
        $this->delete(route('manajer-mutu.muk.skema.destroy', $skema))->assertSessionHas('success');
        $this->assertModelMissing($folder);
        $this->delete(route('manajer-mutu.muk.tahun.destroy', $tahun))->assertSessionHas('success');
        $this->assertModelMissing($tahun);
    }

    public function test_upload_banyak_file_edit_pindah_preview_download(): void
    {
        $folder = $this->folder();
        $lain   = $this->folder('Office Manager', 'Metode Terstruktur');
        $luar   = $this->folder('Office Manager', 'Lama', $this->tahun(2025));

        $this->post(route('manajer-mutu.muk.file.store', $folder), ['files' => [
            $this->pdf('10 FR.IA 01 Ceklis.pdf'), $this->pdf('Panduan Asesor.pdf'), $this->pdf('02 FR.APL 01 Permohonan.pdf'),
        ]])->assertSessionHas('success', '3 file diunggah ke folder "Metode Portofolio".');

        // Nomor di depan nama file dibuang dari nama; urutan ikut nama file (alami: 02 sebelum 10), tanpa kolom urutan
        $docs = $folder->dokumensUrut();
        $this->assertSame(['FR.APL 01 Permohonan', 'FR.IA 01 Ceklis', 'Panduan Asesor'], $docs->pluck('nama_dokumen')->all());
        $this->assertSame([null, null, null], $docs->pluck('urutan')->all());
        $dok = $docs->first();
        $this->assertSame('muk', $dok->jenis);
        $this->assertSame('02 FR.APL 01 Permohonan.pdf', $dok->file_name);
        $this->assertStringStartsWith('manajer-mutu/muk/', $dok->file_path);
        Storage::disk('private')->assertExists($dok->file_path);

        // Nama file sama di folder yang sama dilewati
        $this->post(route('manajer-mutu.muk.file.store', $folder), ['files' => [$this->pdf('Panduan Asesor.pdf')]])->assertSessionHas('error');
        $this->assertSame(3, $folder->dokumens()->count());
        // Format terlarang
        $this->post(route('manajer-mutu.muk.file.store', $folder), ['files' => [UploadedFile::fake()->create('x.exe', 1)]])->assertSessionHasErrors('files.0');

        $this->get(route('manajer-mutu.muk.index', ['tahun' => $folder->skema->muk_tahun_id, 'skema' => $folder->muk_skema_id, 'folder' => $folder->id]))
            ->assertOk()->assertSee('FR.APL 01 Permohonan')->assertSee(route('manajer-mutu.dokumen.preview', ['muk', $dok]), false);
        $this->get(route('manajer-mutu.dokumen.preview', ['muk', $dok]))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get(route('manajer-mutu.dokumen.download', ['muk', $dok]))->assertOk();

        // Pindah folder (tahun sama) boleh, ke tahun lain ditolak
        $this->put(route('manajer-mutu.muk.file.update', $dok), ['nama_dokumen' => 'APL 01', 'muk_folder_id' => $lain->id])->assertSessionHasNoErrors();
        $this->assertSame([$lain->id, 'APL 01'], [$dok->fresh()->muk_folder_id, $dok->fresh()->nama_dokumen]);
        $this->put(route('manajer-mutu.muk.file.update', $dok), ['nama_dokumen' => 'APL 01', 'muk_folder_id' => $luar->id])->assertSessionHasErrors('muk_folder_id');

        // Cari di tahun
        $this->get(route('manajer-mutu.muk.index', ['tahun' => $folder->skema->muk_tahun_id, 'q' => 'Panduan']))
            ->assertViewHas('hasilCari', fn ($h) => $h->pluck('nama_dokumen')->all() === ['Panduan Asesor']);

        // Rute generik untuk MUK sudah tidak dipakai; jenis lain tetap
        $this->assertContains($this->post('/manajer-mutu/muk', ['nama_dokumen' => 'x'])->status(), [404, 405]);
        $this->assertContains($this->delete(route('manajer-mutu.dokumen.destroy', ['muk', $dok]))->status(), [404, 405]);
        $this->assertModelExists($dok);
    }

    public function test_impor_zip_cek_lalu_proses_dan_aman_diulang(): void
    {
        $tahun = $this->tahun(2026);
        MukSkema::create(['muk_tahun_id' => $tahun->id, 'nama' => 'staf administrasi']); // sudah ada, beda huruf
        $zip = $this->zipContoh();
        $upload = fn () => new UploadedFile($zip, 'MUK 2026.zip', 'application/zip', null, true);

        $res = $this->post(route('manajer-mutu.muk.impor.cek'), ['tahun' => 2026, 'zip' => $upload()])->assertOk()
            ->assertViewIs('manajer-mutu.muk.impor')
            ->assertSee('Proses Impor 6 File')
            ->assertSee('virus.exe')->assertSee('Format .exe tidak didukung')
            ->assertSee('catatan.pdf')->assertSee('Tidak berada di dalam folder skema')
            ->assertSee('palsu.pdf')->assertSee('Isi file tidak sesuai formatnya')
            ->assertDontSee('DS_Store')->assertDontSee('sementara');
        $hasil = $res->viewData('hasil');
        $this->assertSame([6, 0, 3, 1, 5], [$hasil['baru'], $hasil['ada'], $hasil['lewat'], $hasil['skema'], $hasil['folder']]);
        $this->assertSame(0, DokumenManajerMutu::count(), 'cek belum menyimpan apa pun');
        $token = $res->viewData('token');

        $this->post(route('manajer-mutu.muk.impor.proses'), ['token' => 'salah'])->assertSessionHas('error');
        $this->post(route('manajer-mutu.muk.impor.proses'), ['token' => $token])->assertSessionHas('success')->assertSessionHas('impor_lewat');
        // Token sudah terpakai
        $this->post(route('manajer-mutu.muk.impor.proses'), ['token' => $token])->assertSessionHas('error');

        $this->assertSame(6, DokumenManajerMutu::where('jenis', 'muk')->count());
        $this->assertSame(2, MukSkema::where('muk_tahun_id', $tahun->id)->count(), 'Staf Administrasi digabung, tidak dobel');
        $this->assertSame(2, $this->hitung($tahun, 'staf administrasi', 'Metode Portofolio'));
        $this->assertSame(1, $this->hitung($tahun, 'staf administrasi', 'Umum'));
        $this->assertSame(1, $this->hitung($tahun, 'staf administrasi', 'Contoh Output TPD'));
        $this->assertSame(1, $this->hitung($tahun, 'staf administrasi', 'Metode Portofolio - Bukti'));
        $this->assertSame(1, $this->hitung($tahun, 'Office Manager', 'Metode Terstruktur'));

        $apl = DokumenManajerMutu::where('file_name', '02 FR.APL 01 Permohonan.docx')->firstOrFail();
        $this->assertSame(['FR.APL 01 Permohonan', null, $this->mutu->id], [$apl->nama_dokumen, $apl->urutan, $apl->uploaded_by]);
        Storage::disk('private')->assertExists($apl->file_path);
        $this->assertEmpty(Storage::disk('private')->files('manajer-mutu/impor-muk'), 'ZIP sementara dihapus');

        // Diulang: semua sudah ada
        $res = $this->post(route('manajer-mutu.muk.impor.cek'), ['tahun' => 2026, 'zip' => $upload()])->assertOk();
        $this->assertSame([0, 6], [$res->viewData('hasil')['baru'], $res->viewData('hasil')['ada']]);
        $res->assertDontSee('Proses Impor');
        $this->post(route('manajer-mutu.muk.impor.batal'))->assertSessionHas('success');
        $this->assertEmpty(Storage::disk('private')->files('manajer-mutu/impor-muk'));

        // Tahun baru dibuat saat proses, bukan saat cek
        $res = $this->post(route('manajer-mutu.muk.impor.cek'), ['tahun' => 2030, 'zip' => $upload()])->assertOk()->assertSee('tahun baru');
        $this->assertNull(MukTahun::where('tahun', 2030)->first());
        $this->post(route('manajer-mutu.muk.impor.proses'), ['token' => $res->viewData('token')]);
        $this->assertSame('berlaku', MukTahun::where('tahun', 2030)->value('status'));

        $this->post(route('manajer-mutu.muk.impor.cek'), ['tahun' => 2026, 'zip' => UploadedFile::fake()->create('x.rar', 5)])->assertSessionHasErrors('zip');
    }

    public function test_impor_zip_satu_skema_tidak_dianggap_pembungkus(): void
    {
        $pdf = "%PDF-1.4\n% uji\n";
        $buat = function (string $nama, array $isi) {
            $path = $this->tmp . '/' . $nama;
            $z = new ZipArchive();
            $z->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
            foreach ($isi as $n => $d) {
                $z->addFromString($n, $d);
            }
            $z->close();
            return $path;
        };

        // Satu folder skema berisi folder/file → folder teratas = skema, bukan pembungkus
        $this->artisan('smm:impor-muk', ['sumber' => $buat('satu.zip', [
            'Receptionist/Metode Portofolio/01 FR.APL 01.pdf' => $pdf,
            'Receptionist/Metode Portofolio/02 FR.APL 02.pdf' => $pdf,
        ]), '--tahun' => 2026])->assertExitCode(0);
        $tahun = MukTahun::where('tahun', 2026)->first();
        $this->assertSame(2, $this->hitung($tahun, 'Receptionist', 'Metode Portofolio'));

        // Skema yang sudah ada tetap dikenali walau isinya bersubfolder lebih dalam
        $this->artisan('smm:impor-muk', ['sumber' => $buat('dalam.zip', [
            'receptionist/Metode Observasi/Lampiran/01 Foto.pdf' => $pdf,
        ]), '--tahun' => 2026])->assertExitCode(0);
        $this->assertSame(1, $this->hitung($tahun, 'Receptionist', 'Metode Observasi - Lampiran'));
        $this->assertSame(1, MukSkema::count());
    }

    public function test_command_impor_dari_zip_dan_folder(): void
    {
        $zip = $this->zipContoh();

        $this->artisan('smm:impor-muk', ['sumber' => $zip, '--tahun' => 2027, '--coba' => true])
            ->expectsOutputToContain('[COBA, tidak ada yang disimpan] Tahun 2027: 6 file baru, 0 sudah ada, 3 dilewati')
            ->assertExitCode(0);
        $this->assertSame(0, MukTahun::count());

        $this->artisan('smm:impor-muk', ['sumber' => $zip, '--tahun' => 2027])
            ->expectsOutputToContain('Tahun 2027: 6 file baru')->assertExitCode(0);
        $this->assertSame(6, DokumenManajerMutu::count());

        // Dari folder hasil extract: semuanya sudah ada
        $dir = $this->tmp . '/extract';
        $z = new ZipArchive();
        $z->open($zip);
        $z->extractTo($dir);
        $z->close();
        $this->artisan('smm:impor-muk', ['sumber' => $dir, '--tahun' => 2027])
            ->expectsOutputToContain('0 file baru, 6 sudah ada')->assertExitCode(0);
        $this->assertFileExists($dir . '/MUK 2026/Office Manager/Metode Terstruktur/10 FR.IA 01 Ceklis.pdf', 'file sumber tidak dihapus');

        $this->artisan('smm:impor-muk', ['sumber' => $zip])->assertExitCode(1);
        $this->artisan('smm:impor-muk', ['sumber' => $this->tmp . '/tidak-ada.zip', '--tahun' => 2027])->assertExitCode(1);
    }

    public function test_migrasi_memindahkan_muk_lama(): void
    {
        $migrasi = require database_path('migrations/2026_12_27_090000_create_muk_tahun_skema_folder.php');
        $migrasi->down();

        $skema = Skema::create(['code' => 'SK-1', 'name' => 'Staf Administrasi', 'jenis_skema' => 'okupasi', 'fee' => 0, 'is_active' => true]);
        $baris = fn (string $nama, string $tgl, ?int $skemaId, string $status) => DB::table('dokumen_manajer_mutu')->insertGetId([
            'jenis' => 'muk', 'status' => $status, 'nama_dokumen' => $nama, 'skema_id' => $skemaId, 'tanggal_dokumen' => $tgl,
            'file_path' => 'manajer-mutu/muk/' . md5($nama) . '.pdf', 'file_name' => "{$nama}.pdf", 'file_mime' => 'application/pdf', 'file_size' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $a = $baris('MUK A', '2025-03-01', $skema->id, 'berlaku');
        $b = $baris('MUK B', '2025-05-01', $skema->id, 'tidak_berlaku');
        $c = $baris('MUK C', '2024-01-01', null, 'tidak_berlaku');

        $migrasi->up();

        $this->assertSame(['2024' => 'tidak_berlaku', '2025' => 'berlaku'], MukTahun::orderBy('tahun')->pluck('status', 'tahun')->mapWithKeys(fn ($s, $t) => [(string) $t => $s])->all());
        $fa = DokumenManajerMutu::find($a)->mukFolder;
        $this->assertSame(['Lainnya', 'Staf Administrasi', 2025], [$fa->nama, $fa->skema->nama, $fa->skema->tahun->tahun]);
        $this->assertSame($fa->id, DokumenManajerMutu::find($b)->muk_folder_id);
        $this->assertSame('Tanpa Skema', DokumenManajerMutu::find($c)->mukFolder->skema->nama);
    }

    public function test_role_lain_ditolak(): void
    {
        $this->actingAs($this->makeUserWithRole('admin'));
        $this->get(route('manajer-mutu.muk.index'))->assertForbidden();
        $this->post(route('manajer-mutu.muk.tahun.store'), ['tahun' => 2026, 'status' => 'berlaku'])->assertForbidden();
        $this->assertSame(0, MukTahun::count());
    }
}

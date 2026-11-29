<?php

namespace Tests\Feature\PraAsesmenMenyusul;

use App\Models\AplDuaJawaban;
use App\Models\AplSatu;
use App\Services\PraAsesmenLspService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\MakesPraAsesmenFixtures;
use Tests\TestCase;

class PraAsesmenLspServiceTest extends TestCase
{
    use RefreshDatabase, MakesPraAsesmenFixtures;

    private function service(): PraAsesmenLspService
    {
        return app(PraAsesmenLspService::class);
    }

    public function test_fill_all_creates_three_submitted_documents_marked_lsp(): void
    {
        $admin = $this->makeAdmin();
        $a     = $this->makeBatch(1, true)->first();

        $this->service()->fillAll($a, $admin, ['nik' => '3201010101010001', 'gender' => 'P', 'birth_date' => '1990-05-01']);

        $a->refresh()->load(['aplsatu', 'apldua', 'frak01']);
        foreach ([$a->aplsatu, $a->apldua, $a->frak01] as $doc) {
            $this->assertNotNull($doc);
            $this->assertSame('submitted', $doc->status);
            $this->assertTrue($doc->diisi_oleh_lsp);
            $this->assertSame($admin->id, $doc->diisi_oleh);
        }
        $this->assertSame('3201010101010001', $a->nik);
        $this->assertSame('3201010101010001', $a->aplsatu->nik);
        $this->assertSame('Perempuan', $a->aplsatu->jenis_kelamin);
    }

    public function test_apl02_defaults_all_elemen_to_k(): void
    {
        $skema = $this->makeSkemaWithElemens(3);
        $a     = $this->makeBatch(1, true, 'registered', $skema)->first();

        $apl02 = $this->service()->fillApl02($a, $this->makeAdmin());

        $this->assertSame(3, $apl02->jawabans()->count());
        $this->assertSame(3, $apl02->jawabans()->where('jawaban', 'K')->count());
    }

    public function test_fill_twice_is_idempotent(): void
    {
        $skema = $this->makeSkemaWithElemens(3);
        $a     = $this->makeBatch(1, true, 'registered', $skema)->first();
        $admin = $this->makeAdmin();

        $this->service()->fillAll($a, $admin, ['birth_date' => '1990-05-01']);
        $this->service()->fillAll($a->fresh(), $admin, ['birth_date' => '1990-05-01']);

        $this->assertSame(1, AplSatu::where('asesmen_id', $a->id)->count());
        $this->assertSame(3, AplDuaJawaban::whereHas('aplDua', fn($q) => $q->where('asesmen_id', $a->id))->count());
    }

    public function test_verified_document_is_not_overwritten(): void
    {
        $a = $this->makeBatch(1, true)->first();
        AplSatu::create([
            'asesmen_id' => $a->id, 'nama_lengkap' => 'X', 'nik' => '1111111111111111',
            'tempat_lahir' => 'Bandung', 'tanggal_lahir' => '1990-01-01', 'jenis_kelamin' => 'Laki-laki',
            'alamat_rumah' => '-', 'email' => 'x@example.test', 'status' => 'verified',
        ]);

        $result = $this->service()->fillApl01($a->fresh(), $this->makeAdmin(), ['nik' => '2222222222222222']);

        $this->assertNull($result);
        $this->assertSame('1111111111111111', AplSatu::where('asesmen_id', $a->id)->value('nik'));
    }

    public function test_apl01_by_lsp_creates_default_bukti_as_tidak_ada(): void
    {
        $a = $this->makeBatch(1, true)->first();

        $apl01 = $this->service()->fillApl01($a, $this->makeAdmin(), ['birth_date' => '1990-05-01']);

        $bukti = $apl01->buktiKelengkapan()->get();
        $this->assertCount(6, $bukti);
        $this->assertSame(['Tidak Ada'], $bukti->pluck('status')->unique()->values()->all());
        $this->assertEqualsCanonicalizing(['persyaratan_dasar', 'administratif'], $bukti->pluck('kategori')->unique()->values()->all());
    }

    public function test_refill_apl01_keeps_existing_bukti_status(): void
    {
        $a     = $this->makeBatch(1, true)->first();
        $admin = $this->makeAdmin();
        $apl01 = $this->service()->fillApl01($a, $admin, ['birth_date' => '1990-05-01']);
        $apl01->buktiKelengkapan()->where('nama_dokumen', 'Foto Copy KTP')->update(['status' => 'Ada Memenuhi Syarat']);

        $this->service()->fillApl01($a->fresh(), $admin, ['birth_date' => '1990-05-01']);

        $this->assertSame(6, $apl01->buktiKelengkapan()->count());
        $this->assertSame('Ada Memenuhi Syarat', $apl01->buktiKelengkapan()->where('nama_dokumen', 'Foto Copy KTP')->value('status'));
    }

    public function test_apl01_skipped_without_birth_date(): void
    {
        $a = $this->makeBatch(1, true)->first();

        $result = $this->service()->fillAll($a, $this->makeAdmin());

        $this->assertNull($result['apl01']);
        $this->assertNotNull($result['apl02']);
        $this->assertNotNull($result['frak01']);
        $this->assertFalse($a->fresh()->statusDokumenMenyusul()['apl01']);
    }

    public function test_signature_applied_when_user_has_signature(): void
    {
        $a = $this->makeBatch(1, true)->first();
        $a->user->update(['signature' => 'iVBORw0KGgoAAAA']);

        $this->service()->fillAll($a->fresh(), $this->makeAdmin(), ['birth_date' => '1990-05-01']);

        $a->refresh()->load(['aplsatu', 'apldua', 'frak01']);
        $this->assertSame('iVBORw0KGgoAAAA', $a->aplsatu->ttd_pemohon);
        $this->assertSame('iVBORw0KGgoAAAA', $a->apldua->ttd_asesi);
        $this->assertSame('iVBORw0KGgoAAAA', $a->frak01->ttd_asesi);
    }

    public function test_save_signature_stores_on_user_and_documents(): void
    {
        $a     = $this->makeBatch(1, true)->first();
        $admin = $this->makeAdmin();
        $this->service()->fillAll($a, $admin, ['birth_date' => '1990-05-01']);

        $this->service()->saveSignature($a->fresh(), UploadedFile::fake()->image('ttd.png', 200, 80), $admin);

        $a->refresh()->load(['user', 'aplsatu']);
        $this->assertNotEmpty($a->user->signature);
        $this->assertSame($a->user->signature, $a->aplsatu->ttd_pemohon);
    }

    public function test_save_signature_rejects_non_image(): void
    {
        $a = $this->makeBatch(1, true)->first();

        $this->expectException(ValidationException::class);
        $this->service()->saveSignature($a, UploadedFile::fake()->create('ttd.txt', 1, 'text/plain'), $this->makeAdmin());
    }
}

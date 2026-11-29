<?php

namespace Tests\Feature\PraAsesmenMenyusul;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\Concerns\MakesPraAsesmenFixtures;
use Tests\TestCase;

class FormAdminTest extends TestCase
{
    use RefreshDatabase, MakesPraAsesmenFixtures;

    private function apl01Payload(array $overrides = []): array
    {
        return array_merge([
            'nama_lengkap'           => 'Ani Lestari',
            'nik'                    => '3201010101010001',
            'tempat_lahir'           => 'Bandung',
            'tanggal_lahir'          => '1990-05-01',
            'jenis_kelamin'          => 'Perempuan',
            'alamat_rumah'           => 'Jl. Merdeka 1',
            'hp'                     => '081234567890',
            'email'                  => 'ani@example.test',
            'kualifikasi_pendidikan' => 'S1',
            'nama_institusi'         => 'PT JISS',
            'jabatan'                => 'Staf',
        ], $overrides);
    }

    public function test_form_renders_three_tabs(): void
    {
        $a = $this->makeBatch(1, true)->first();

        $this->actingAs($this->makeAdmin())
            ->get(route('admin.pra-asesmen-menyusul.form', $a))
            ->assertOk()
            ->assertSee('APL-01')
            ->assertSee('APL-02')
            ->assertSee('FR.AK.01')
            ->assertSee('Elemen 1');
    }

    public function test_save_apl01_stores_biodata_and_marks_lsp(): void
    {
        $admin = $this->makeAdmin();
        $a     = $this->makeBatch(1, true)->first();

        $this->actingAs($admin)
            ->post(route('admin.pra-asesmen-menyusul.apl01', $a), $this->apl01Payload())
            ->assertRedirect(route('admin.pra-asesmen-menyusul.form', [$a, 'tab' => 'apl01']));

        $apl01 = $a->fresh()->aplsatu;
        $this->assertSame('submitted', $apl01->status);
        $this->assertTrue($apl01->diisi_oleh_lsp);
        $this->assertSame('Perempuan', $apl01->jenis_kelamin);
        $this->assertSame('Staf', $apl01->jabatan);
        $this->assertSame('3201010101010001', $a->fresh()->nik);
    }

    public function test_save_apl01_validates_nik(): void
    {
        $a = $this->makeBatch(1, true)->first();

        $this->actingAs($this->makeAdmin())
            ->post(route('admin.pra-asesmen-menyusul.apl01', $a), $this->apl01Payload(['nik' => '123']))
            ->assertSessionHasErrors('nik');

        $this->assertNull($a->fresh()->aplsatu);
    }

    public function test_save_apl01_rejects_nik_used_by_other_asesmen(): void
    {
        $this->makeBatch(1, false)->first()->update(['nik' => '3201010101019999']);
        $a = $this->makeBatch(1, true)->first();

        $this->actingAs($this->makeAdmin())
            ->post(route('admin.pra-asesmen-menyusul.apl01', $a), $this->apl01Payload(['nik' => '3201010101019999']))
            ->assertSessionHasErrors('nik');

        $this->assertNull($a->fresh()->nik);
    }

    public function test_save_apl01_allows_own_existing_nik(): void
    {
        $a = $this->makeBatch(1, true)->first();
        $a->update(['nik' => '3201010101010001']);

        $this->actingAs($this->makeAdmin())
            ->post(route('admin.pra-asesmen-menyusul.apl01', $a), $this->apl01Payload(['nik' => '3201010101010001']))
            ->assertSessionHasNoErrors();
    }

    public function test_form_shows_bukti_kelengkapan_after_apl01_saved(): void
    {
        $admin = $this->makeAdmin();
        $a     = $this->makeBatch(1, true)->first();
        $this->actingAs($admin)->post(route('admin.pra-asesmen-menyusul.apl01', $a), $this->apl01Payload());

        $this->actingAs($admin)
            ->get(route('admin.pra-asesmen-menyusul.form', [$a, 'tab' => 'apl01']))
            ->assertOk()
            ->assertSee('Bukti Kelengkapan')
            ->assertSee('Foto Copy KTP');
    }

    public function test_admin_can_update_bukti_status(): void
    {
        $admin = $this->makeAdmin();
        $a     = $this->makeBatch(1, true)->first();
        $this->actingAs($admin)->post(route('admin.pra-asesmen-menyusul.apl01', $a), $this->apl01Payload());
        $bukti = $a->fresh()->aplsatu->buktiKelengkapan()->orderBy('id')->get();

        $this->actingAs($admin)->post(route('admin.pra-asesmen-menyusul.bukti', $a), [
            'status'  => [$bukti[0]->id => 'Ada Memenuhi Syarat', $bukti[1]->id => 'Ada Tidak Memenuhi Syarat'],
            'catatan' => [$bukti[1]->id => 'Ijazah buram'],
        ])->assertRedirect(route('admin.pra-asesmen-menyusul.form', [$a, 'tab' => 'apl01']));

        $this->assertSame('Ada Memenuhi Syarat', $bukti[0]->fresh()->status);
        $this->assertSame('Ada Tidak Memenuhi Syarat', $bukti[1]->fresh()->status);
        $this->assertSame('Ijazah buram', $bukti[1]->fresh()->catatan);
        $this->assertSame('Tidak Ada', $bukti[2]->fresh()->status);
    }

    public function test_bukti_of_other_asesmen_is_ignored(): void
    {
        $admin = $this->makeAdmin();
        $a     = $this->makeBatch(1, true)->first();
        $lain  = $this->makeBatch(1, true)->first();
        $this->actingAs($admin)->post(route('admin.pra-asesmen-menyusul.apl01', $a), $this->apl01Payload());
        $this->actingAs($admin)->post(route('admin.pra-asesmen-menyusul.apl01', $lain), $this->apl01Payload(['nik' => '3201010101010009']));
        $buktiLain = $lain->fresh()->aplsatu->buktiKelengkapan()->first();

        $this->actingAs($admin)->post(route('admin.pra-asesmen-menyusul.bukti', $a), [
            'status' => [$buktiLain->id => 'Ada Memenuhi Syarat'],
        ]);

        $this->assertSame('Tidak Ada', $buktiLain->fresh()->status);
    }

    public function test_bukti_locked_when_apl01_verified(): void
    {
        $admin = $this->makeAdmin();
        $a     = $this->makeBatch(1, true)->first();
        $this->actingAs($admin)->post(route('admin.pra-asesmen-menyusul.apl01', $a), $this->apl01Payload());
        $apl01 = $a->fresh()->aplsatu;
        $apl01->update(['status' => 'verified']);
        $bukti = $apl01->buktiKelengkapan()->first();

        $this->actingAs($admin)->post(route('admin.pra-asesmen-menyusul.bukti', $a), [
            'status' => [$bukti->id => 'Ada Memenuhi Syarat'],
        ])->assertSessionHas('error');

        $this->assertSame('Tidak Ada', $bukti->fresh()->status);
    }

    public function test_save_apl02_stores_answers_and_marks_lsp(): void
    {
        $skema = $this->makeSkemaWithElemens(2);
        $a     = $this->makeBatch(1, true, 'registered', $skema)->first();
        $ids   = $skema->unitKompetensis()->first()->elemens()->orderBy('urutan')->pluck('id');

        $this->actingAs($this->makeAdmin())->post(route('admin.pra-asesmen-menyusul.apl02', $a), [
            'jawaban' => [$ids[0] => 'K', $ids[1] => 'BK'],
            'bukti'   => [$ids[0] => 'Sertifikat pelatihan'],
        ])->assertRedirect();

        $apl02 = $a->fresh()->apldua;
        $this->assertTrue($apl02->diisi_oleh_lsp);
        $this->assertSame('BK', $apl02->jawabans()->where('elemen_id', $ids[1])->value('jawaban'));
        $this->assertSame('Sertifikat pelatihan', $apl02->jawabans()->where('elemen_id', $ids[0])->value('bukti'));
    }

    public function test_save_frak01_stores_bukti(): void
    {
        $a = $this->makeBatch(1, true)->first();

        $this->actingAs($this->makeAdmin())->post(route('admin.pra-asesmen-menyusul.frak01', $a), [
            'bukti_observasi_langsung'  => 1,
            'bukti_pertanyaan_tertulis' => 1,
        ])->assertRedirect();

        $frak01 = $a->fresh()->frak01;
        $this->assertSame('submitted', $frak01->status);
        $this->assertTrue($frak01->bukti_observasi_langsung);
        $this->assertTrue($frak01->bukti_pertanyaan_tertulis);
        $this->assertFalse($frak01->bukti_verifikasi_portofolio);
    }

    public function test_upload_signature_applies_to_documents(): void
    {
        $admin = $this->makeAdmin();
        $a     = $this->makeBatch(1, true)->first();
        $this->actingAs($admin)->post(route('admin.pra-asesmen-menyusul.apl01', $a), $this->apl01Payload());

        $this->actingAs($admin)->post(route('admin.pra-asesmen-menyusul.ttd', $a), [
            'ttd' => UploadedFile::fake()->image('ttd.png', 200, 80),
        ])->assertRedirect();

        $a->refresh()->load(['user', 'aplsatu']);
        $this->assertNotEmpty($a->user->signature);
        $this->assertNotEmpty($a->aplsatu->ttd_pemohon);
    }

    public function test_form_404_for_unflagged_asesmen(): void
    {
        $a = $this->makeBatch(1, false)->first();

        $this->actingAs($this->makeAdmin())
            ->get(route('admin.pra-asesmen-menyusul.form', $a))
            ->assertNotFound();
    }

    public function test_non_admin_forbidden(): void
    {
        $a = $this->makeBatch(1, true)->first();

        $response = $this->actingAs($this->makeUserWithRole('tuk'))
            ->post(route('admin.pra-asesmen-menyusul.apl01', $a), $this->apl01Payload());

        $this->assertContains($response->status(), [302, 403]);
        $this->assertNull($a->fresh()->aplsatu);
    }
}

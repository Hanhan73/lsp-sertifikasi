<?php

namespace Tests\Feature\ManajerMutu;

use App\Models\AplSatu;
use App\Models\Asesmen;
use App\Models\FrAk03UmpanBalik;
use App\Models\FrAk04;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Surveilans\SurveilansTestHelpers;
use Tests\TestCase;

class RekamAsesiTest extends TestCase
{
    use RefreshDatabase, SurveilansTestHelpers;

    private User $mutu;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mutu = $this->makeUserWithRole('manajer_mutu');
        $this->actingAs($this->mutu);
    }

    private function apl01(Asesmen $a): AplSatu
    {
        return AplSatu::create([
            'asesmen_id' => $a->id, 'nama_lengkap' => $a->full_name, 'nik' => '3201010101010001', 'tempat_lahir' => 'Bandung',
            'tanggal_lahir' => '2000-01-01', 'jenis_kelamin' => 'Laki-laki', 'kebangsaan' => 'Indonesia', 'alamat_rumah' => 'Jl. A',
            'email' => 'a@example.test', 'tujuan_asesmen' => 'Sertifikasi', 'status' => 'submitted',
        ]);
    }

    public function test_alur_tuk_batch_mandiri_dan_dokumen(): void
    {
        [$a, $b] = $this->makeScheduledBatch(2, 'assessed')->all();
        $this->submitDocs($a);
        $this->apl01($a);
        $this->giveRekomendasi($a, 'K');
        FrAk03UmpanBalik::create(['asesmen_id' => $a->id, 'schedule_id' => $a->schedule_id, 'submitted_at' => now(),
            'jawaban' => array_fill(0, 10, ['jawaban' => 'ya', 'catatan' => null])]);

        $mandiri = Asesmen::create(['user_id' => $this->makeUserWithRole('asesi')->id, 'tuk_id' => $a->tuk_id, 'skema_id' => $a->skema_id,
            'full_name' => 'Asesi Mandiri Satu', 'registration_date' => now(), 'status' => 'data_completed', 'is_collective' => false]);

        $dummy = $this->makeBatch(1, false, 'scheduled', $a->skema, $a->tuk)->first();
        $dummy->user->forceFill(['is_dummy' => true])->save();
        $baru = Asesmen::create(['user_id' => $this->makeUserWithRole('asesi')->id, 'tuk_id' => $a->tuk_id,
            'full_name' => 'Baru Daftar', 'registration_date' => now(), 'status' => 'registered', 'is_collective' => false]);

        $this->get(route('manajer-mutu.rekam-asesi.index'))->assertOk()->assertSee($a->tuk->name)->assertSee('3 asesi');
        $this->get(route('manajer-mutu.rekam-asesi.tuk', $a->tuk_id))->assertOk()
            ->assertSee($a->collective_batch_id)->assertSee('Mandiri')->assertDontSee($dummy->collective_batch_id);
        $this->get(route('manajer-mutu.rekam-asesi.mandiri', $a->tuk_id))->assertOk()
            ->assertSee('Asesi Mandiri Satu')->assertDontSee('Baru Daftar');

        $halaman = $this->get(route('manajer-mutu.rekam-asesi.batch', [$a->tuk_id, $a->collective_batch_id]))->assertOk()
            ->assertSee($a->full_name)->assertSee($b->full_name)->assertSee('Belum ada');
        foreach (['apl01', 'apl02', 'frak01', 'frak03', 'berita-acara'] as $dok) {
            $halaman->assertSee(route('manajer-mutu.rekam-asesi.dokumen', [$a, $dok]), false);
        }

        foreach (['apl01', 'apl02', 'frak01', 'frak03', 'berita-acara'] as $dok) {
            $r = $this->get(route('manajer-mutu.rekam-asesi.dokumen', [$a, $dok]) . '?preview=1');
            $r->assertOk();
            $this->assertStringStartsWith('%PDF', $r->getContent(), $dok);
        }
        $this->get(route('manajer-mutu.rekam-asesi.dokumen', [$a, 'frak04']))->assertNotFound();
        $this->get(route('manajer-mutu.rekam-asesi.dokumen', [$b, 'apl01']))->assertNotFound();
        $this->get(route('manajer-mutu.rekam-asesi.dokumen', [$dummy, 'apl01']))->assertNotFound();

        $zip = $this->get(route('manajer-mutu.rekam-asesi.zip', $a))->assertOk();
        $file = $zip->baseResponse->getFile()->getPathname();
        $arsip = new \ZipArchive();
        $this->assertTrue($arsip->open($file) === true);
        $this->assertSame(5, $arsip->numFiles);
        $arsip->close();
    }

    public function test_umpan_balik_dan_banding_draf_tidak_ditampilkan(): void
    {
        $a = $this->makeScheduledBatch(1, 'assessed')->first();
        $umpanBalik = FrAk03UmpanBalik::create(['asesmen_id' => $a->id, 'schedule_id' => $a->schedule_id,
            'jawaban' => array_fill(0, 10, ['jawaban' => 'ya', 'catatan' => null])]);
        $banding = FrAk04::create(['asesmen_id' => $a->id, 'nama_asesi' => $a->full_name, 'status' => 'draft']);

        $halaman = route('manajer-mutu.rekam-asesi.batch', [$a->tuk_id, $a->collective_batch_id]);
        $this->get($halaman)->assertOk()
            ->assertDontSee(route('manajer-mutu.rekam-asesi.dokumen', [$a, 'frak03']), false)
            ->assertDontSee(route('manajer-mutu.rekam-asesi.dokumen', [$a, 'frak04']), false);
        $this->get(route('manajer-mutu.rekam-asesi.dokumen', [$a, 'frak03']))->assertNotFound();
        $this->get(route('manajer-mutu.rekam-asesi.dokumen', [$a, 'frak04']))->assertNotFound();

        // Status submitted tapi tanpa tanda tangan: tetap disembunyikan.
        $banding->update(['status' => 'submitted', 'submitted_at' => now()]);
        $this->get(route('manajer-mutu.rekam-asesi.dokumen', [$a, 'frak04']))->assertNotFound();

        $umpanBalik->update(['submitted_at' => now()]);
        $banding->update(['ttd_asesi' => base64_encode('ttd'), 'nama_ttd_asesi' => $a->full_name, 'tanggal_ttd_asesi' => now()]);
        $this->get($halaman)->assertOk()
            ->assertSee(route('manajer-mutu.rekam-asesi.dokumen', [$a, 'frak03']), false)
            ->assertSee(route('manajer-mutu.rekam-asesi.dokumen', [$a, 'frak04']), false);
    }

    public function test_filter_skema_dan_cari(): void
    {
        $a = $this->makeScheduledBatch(1, 'assessed')->first();
        $lain = $this->makeBatch(1, false, 'scheduled', null, $a->tuk)->first();

        $this->get(route('manajer-mutu.rekam-asesi.tuk', [$a->tuk_id, 'skema_id' => $a->skema_id]))->assertOk()
            ->assertSee($a->collective_batch_id)->assertDontSee($lain->collective_batch_id);
        $this->get(route('manajer-mutu.rekam-asesi.index', ['q' => 'Peserta 1']))->assertOk()
            ->assertSee($a->full_name)->assertSee($lain->full_name);
    }

    public function test_role_lain_ditolak(): void
    {
        $a = $this->makeScheduledBatch(1, 'assessed')->first();
        $this->apl01($a);
        $this->actingAs($this->makeUserWithRole('asesi'));
        $this->get(route('manajer-mutu.rekam-asesi.index'))->assertForbidden();
        $this->get(route('manajer-mutu.rekam-asesi.dokumen', [$a, 'apl01']))->assertForbidden();
    }
}

<?php

namespace Tests\Feature\Simulasi;

use App\Models\Asesmen;
use App\Models\BeritaAcara;
use App\Models\Certificate;
use App\Models\Payment;
use App\Models\Schedule;
use App\Models\SkHasilUjikom;
use App\Services\DummyCheckpointService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DummyCheckpointTest extends TestCase
{
    use RefreshDatabase, SimulasiTestHelpers;

    private function svc(): DummyCheckpointService
    {
        return app(DummyCheckpointService::class);
    }

    public static function checkpoints(): array
    {
        $cases = [];
        foreach (['mandiri', 'kolektif'] as $jenis) {
            foreach ([
                'terdaftar'       => 'registered',
                'pra_asesmen'     => 'pra_asesmen_started',
                'terjadwal'       => 'scheduled',
                'diases'          => 'assessed',
                'tersertifikasi'  => 'certified',
                'didistribusikan' => 'certificate_distributed',
            ] as $cp => $status) {
                $cases["{$jenis} {$cp}"] = [$jenis, $cp, $status];
            }
        }
        return $cases;
    }

    #[DataProvider('checkpoints')]
    public function test_lompat_each_checkpoint(string $jenis, string $cp, string $status): void
    {
        $d     = $this->makeDummyAccounts();
        $skema = $this->makeSkemaWithElemens();

        $a = $this->svc()->lompat($jenis, $cp, $skema->id, $this->makeAdmin());

        $this->assertSame($status, $a->status);
        $this->assertSame($cp, $this->svc()->checkpointSaatIni($a));
        $this->assertSame($d['tukModel']->id, $a->tuk_id);
        $this->assertTrue($a->skip_payment);
        $this->assertSame($jenis === 'kolektif', (bool) $a->is_collective);
        $this->assertNotNull($d[$jenis]->fresh()->password_changed_at);

        $idx = array_search($cp, array_keys(DummyCheckpointService::CHECKPOINTS));
        if ($idx >= 2) {
            $this->assertSame('submitted', $a->aplsatu->status);
            $this->assertNotNull($a->aplsatu->ttd_pemohon);
            $this->assertFalse((bool) $a->aplsatu->diisi_oleh_lsp);
            $this->assertSame('submitted', $a->apldua->status);
            $this->assertSame(2, $a->apldua->jawabans()->count());
            $this->assertSame('submitted', $a->frak01->status);
        }
        if ($idx >= 3) {
            $this->assertSame('approved', $a->schedule->approval_status);
            $this->assertSame($d['asesorModel']->id, $a->schedule->asesor_id);
            $this->assertNull($a->schedule->sk_number);
            $this->assertTrue($a->schedule->isDummy());
        }
        if ($idx >= 4) {
            $this->assertSame('K', $a->beritaAcaraAsesi->rekomendasi);
            $this->assertTrue((bool) $a->hadir);
        }
        if ($idx >= 5) {
            $this->assertSame('kompeten', $a->result);
            $this->assertTrue($a->canFillSurveilans());
        }
        if ($idx >= 6) {
            $this->assertNotNull($a->distributed_at);
        }

        $this->assertSame(0, SkHasilUjikom::count());
        $this->assertSame(0, Certificate::count());
        $this->assertSame(0, Payment::count());
    }

    public function test_mundur_dari_didistribusikan_ke_pra_asesmen_bersih(): void
    {
        $this->makeDummyAccounts();
        $skema = $this->makeSkemaWithElemens();
        $admin = $this->makeAdmin();

        $this->svc()->lompat('kolektif', 'didistribusikan', $skema->id, $admin);
        $a = $this->svc()->lompat('kolektif', 'pra_asesmen', $skema->id, $admin);

        $this->assertSame('pra_asesmen_started', $a->status);
        $this->assertNull($a->schedule_id);
        $this->assertSame(1, Asesmen::count());
        $this->assertSame(0, Schedule::count());
        $this->assertSame(0, BeritaAcara::count());
    }

    public function test_lompat_ke_kosong_dan_dua_kali_idempoten(): void
    {
        $this->makeDummyAccounts();
        $skema = $this->makeSkemaWithElemens();
        $admin = $this->makeAdmin();

        $this->svc()->lompat('mandiri', 'terjadwal', $skema->id, $admin);
        $this->svc()->lompat('mandiri', 'terjadwal', $skema->id, $admin);
        $this->assertSame(1, Asesmen::count());
        $this->assertSame(1, Schedule::count());

        $this->assertNull($this->svc()->lompat('mandiri', 'kosong', $skema->id, $admin));
        $this->assertSame(0, Asesmen::count());
        $this->assertSame(0, Schedule::count());
        $this->assertSame('kosong', $this->svc()->checkpointSaatIni($this->svc()->asesmenOf('mandiri')));
    }

    public function test_akun_dummy_belum_ada_ditolak(): void
    {
        $skema = $this->makeSkemaWithElemens();

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('belum dibuat');
        $this->svc()->lompat('mandiri', 'terdaftar', $skema->id, $this->makeAdmin());
    }

    public function test_checkpoint_tidak_dikenal_ditolak(): void
    {
        $this->makeDummyAccounts();
        $this->expectException(\InvalidArgumentException::class);
        $this->svc()->lompat('mandiri', 'ngawur', $this->makeSkemaWithElemens()->id, $this->makeAdmin());
    }
}

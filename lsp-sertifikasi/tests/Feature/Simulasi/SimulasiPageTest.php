<?php

namespace Tests\Feature\Simulasi;

use App\Models\Asesmen;
use App\Services\DummyCheckpointService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SimulasiPageTest extends TestCase
{
    use RefreshDatabase, SimulasiTestHelpers;

    public function test_halaman_menampilkan_akun_dan_status(): void
    {
        $this->makeDummyAccounts();
        $skema = $this->makeSkemaWithElemens();
        $admin = $this->makeAdmin();
        app(DummyCheckpointService::class)->lompat('mandiri', 'terjadwal', $skema->id, $admin);

        $this->actingAs($admin)->get(route('admin.simulasi.index'))
            ->assertOk()
            ->assertSee('Asesi Mandiri')->assertSee('Asesi Kolektif')
            ->assertSee('dummy.tuk@sikaplsp.local')->assertSee('dummy.asesor@sikaplsp.local')
            ->assertSee('Terjadwal')->assertSee('Berita Acara')
            ->assertSee('btn-lompat');

        $this->actingAs($admin)->get(route('admin.dashboard'))
            ->assertOk()->assertSee('Akun Simulasi')->assertSee(route('admin.simulasi.index'));
    }

    public function test_akun_belum_dibuat_tetap_tampil(): void
    {
        $this->actingAs($this->makeAdmin())->get(route('admin.simulasi.index'))
            ->assertOk()->assertSee('Akun belum dibuat');
        $this->actingAs($this->makeAdmin())->get(route('admin.dashboard'))->assertOk();
    }

    public function test_lompat_lewat_http(): void
    {
        $d = $this->makeDummyAccounts();
        $skema = $this->makeSkemaWithElemens();
        $admin = $this->makeAdmin();

        $this->actingAs($admin)->postJson(route('admin.simulasi.lompat'), [
            'jenis' => 'kolektif', 'checkpoint' => 'diases', 'skema_id' => $skema->id,
        ])->assertOk()->assertJson(['success' => true]);
        $this->assertSame('assessed', Asesmen::where('user_id', $d['kolektif']->id)->value('status'));

        $this->actingAs($admin)->postJson(route('admin.simulasi.lompat'), [
            'jenis' => 'kolektif', 'checkpoint' => 'ngawur', 'skema_id' => $skema->id,
        ])->assertStatus(422);
    }

    public function test_lompat_tanpa_akun_dummy_422(): void
    {
        $this->actingAs($this->makeAdmin())->postJson(route('admin.simulasi.lompat'), [
            'jenis' => 'mandiri', 'checkpoint' => 'terdaftar', 'skema_id' => $this->makeSkemaWithElemens()->id,
        ])->assertStatus(422)->assertJson(['success' => false]);
    }

    public function test_setujui_jadwal_simulasi_tanpa_sk(): void
    {
        $this->makeDummyAccounts();
        $admin = $this->makeAdmin();
        $a = app(DummyCheckpointService::class)->lompat('kolektif', 'terjadwal', $this->makeSkemaWithElemens()->id, $admin);
        $a->schedule->update(['approval_status' => 'pending_approval', 'approved_at' => null]);
        $a->update(['status' => 'pra_asesmen_started']);

        $this->actingAs($admin)->postJson(route('admin.simulasi.jadwal.setujui', $a->schedule))->assertOk();
        $this->assertSame('approved', $a->schedule->fresh()->approval_status);
        $this->assertNull($a->schedule->fresh()->sk_number);
        $this->assertSame('scheduled', $a->fresh()->status);

        // jadwal riil tidak bisa disetujui dari sini
        $real = $this->makeScheduleFor($this->makeBatch(1, false));
        $this->actingAs($admin)->postJson(route('admin.simulasi.jadwal.setujui', $real))->assertForbidden();
    }

    public function test_non_admin_ditolak(): void
    {
        foreach (['asesi', 'tuk', 'bendahara'] as $role) {
            $res = $this->actingAs($this->makeUserWithRole($role))->get(route('admin.simulasi.index'));
            $this->assertContains($res->status(), [302, 403], $role);
        }
    }
}

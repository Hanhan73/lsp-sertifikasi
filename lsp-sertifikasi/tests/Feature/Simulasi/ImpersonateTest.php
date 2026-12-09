<?php

namespace Tests\Feature\Simulasi;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ImpersonateTest extends TestCase
{
    use RefreshDatabase, SimulasiTestHelpers;

    public function test_admin_login_sebagai_akun_dummy_lalu_kembali(): void
    {
        $d     = $this->makeDummyAccounts();
        $admin = $this->makeAdmin();

        foreach (['tuk' => 'tuk.dashboard', 'asesor' => 'asesor.dashboard', 'mandiri' => 'asesi.dashboard'] as $key => $route) {
            $this->actingAs($admin)
                ->post(route('admin.simulasi.impersonate', $d[$key]))
                ->assertRedirect(route($route));
            $this->assertAuthenticatedAs($d[$key]);
            $this->assertSame($admin->id, session('impersonate_original_id'));

            $this->post(route('admin.asesi.impersonate.stop'))->assertRedirect(route('admin.dashboard'));
            $this->assertAuthenticatedAs($admin);
            $this->assertNull(session('impersonate_original_id'));
        }
    }

    public function test_banner_tampil_saat_login_sebagai(): void
    {
        $d = $this->makeDummyAccounts();
        $this->actingAs($this->makeAdmin())->post(route('admin.simulasi.impersonate', $d['tuk']));

        $this->get(route('tuk.dashboard'))->assertOk()->assertSee('Kembali ke Admin');
    }

    public function test_tidak_bisa_login_sebagai_akun_riil(): void
    {
        $this->makeDummyAccounts();
        $admin = $this->makeAdmin();
        $real  = $this->makeUserWithRole('tuk');

        $this->actingAs($admin)->post(route('admin.simulasi.impersonate', $real))->assertForbidden();
        $this->assertAuthenticatedAs($admin);
    }

    public function test_non_admin_tidak_bisa_login_sebagai(): void
    {
        $d = $this->makeDummyAccounts();
        $asesi = $this->makeUserWithRole('asesi');

        $res = $this->actingAs($asesi)->post(route('admin.simulasi.impersonate', $d['tuk']));
        $this->assertContains($res->status(), [302, 403]);
        $this->assertAuthenticatedAs($asesi);
    }

    public function test_halaman_simulasi_punya_tombol_login(): void
    {
        $d = $this->makeDummyAccounts();
        $this->actingAs($this->makeAdmin())->get(route('admin.simulasi.index'))
            ->assertOk()->assertSee(route('admin.simulasi.impersonate', $d['asesor']));
    }
}

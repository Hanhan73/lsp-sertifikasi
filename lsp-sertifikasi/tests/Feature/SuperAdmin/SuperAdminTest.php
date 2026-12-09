<?php

namespace Tests\Feature\SuperAdmin;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\SurveilansService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\MakesPraAsesmenFixtures;
use Tests\TestCase;

class SuperAdminTest extends TestCase
{
    use RefreshDatabase, MakesPraAsesmenFixtures;

    private function makeSuperAdmin(): User
    {
        $u = $this->makeAdmin();
        $u->forceFill(['is_super_admin' => true])->save();

        return $u;
    }

    // ── Fondasi ─────────────────────────────────────────────────────────

    public function test_hanya_super_admin_bisa_akses(): void
    {
        $this->actingAs($this->makeAdmin())->get(route('super-admin.akun.index'))->assertForbidden();
        $this->actingAs($this->makeAdmin())->get(route('super-admin.audit.index'))->assertForbidden();
        $this->assertContains($this->actingAs($this->makeUserWithRole('direktur'))->get(route('super-admin.akun.index'))->status(), [302, 403]);

        $super = $this->makeSuperAdmin();
        $this->actingAs($super)->get(route('super-admin.akun.index'))->assertOk();
        $this->actingAs($super)->get(route('super-admin.audit.index'))->assertOk();
    }

    public function test_sidebar_super_admin_hanya_untuk_super_admin(): void
    {
        $this->actingAs($this->makeSuperAdmin())->get(route('admin.dashboard'))->assertSee('Kelola Akun')->assertSee('Audit Log');
        $this->actingAs($this->makeAdmin())->get(route('admin.dashboard'))->assertDontSee('Kelola Akun');
    }

    public function test_user_nonaktif_langsung_keluar(): void
    {
        $bendahara = $this->makeUserWithRole('bendahara');
        $this->actingAs($bendahara)->get(route('bendahara.dashboard'))->assertOk();

        $bendahara->forceFill(['is_active' => false])->save();
        $this->get(route('bendahara.dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_login_mengisi_last_login_at(): void
    {
        $u = $this->makeUserWithRole('bendahara', 'bend@example.test');
        $this->post(route('login'), ['email' => 'bend@example.test', 'password' => 'password']);
        $this->assertNotNull($u->fresh()->last_login_at);
    }

    // ── Kelola akun ─────────────────────────────────────────────────────

    public function test_buat_akun_staf_dan_login_dengan_password_sementara(): void
    {
        $super = $this->makeSuperAdmin();

        $res = $this->actingAs($super)->postJson(route('super-admin.akun.store'), [
            'name' => 'Bu Ophie', 'email' => 'Ophie@Example.test', 'role' => 'bendahara',
        ])->assertOk()->assertJson(['success' => true]);
        $password = $res->json('password');

        $u = User::where('email', 'ophie@example.test')->firstOrFail();
        $this->assertSame('bendahara', $u->role);
        $this->assertTrue(AuditLog::where('action', 'akun.buat')->where('subject_id', $u->id)->where('user_id', $super->id)->exists());

        // email sama (beda kapitalisasi) ditolak; role non-staf ditolak
        $this->actingAs($super)->postJson(route('super-admin.akun.store'), ['name' => 'X', 'email' => 'OPHIE@example.test', 'role' => 'admin'])
            ->assertStatus(422);
        $this->actingAs($super)->postJson(route('super-admin.akun.store'), ['name' => 'X', 'email' => 'x@example.test', 'role' => 'asesi'])
            ->assertStatus(422);

        auth()->logout();
        $this->post(route('login'), ['email' => 'ophie@example.test', 'password' => $password]);
        $this->assertAuthenticatedAs($u);
    }

    public function test_ubah_reset_dan_nonaktifkan(): void
    {
        $super = $this->makeSuperAdmin();
        $dir   = $this->makeUserWithRole('direktur');

        $this->actingAs($super)->putJson(route('super-admin.akun.update', $dir), [
            'name' => 'Pak Direktur', 'email' => $dir->email, 'role' => 'manajer_sertifikasi',
        ])->assertOk();
        $this->assertSame('manajer_sertifikasi', $dir->fresh()->role);
        $log = AuditLog::where('action', 'akun.ubah')->latest('id')->first();
        $this->assertSame('manajer_sertifikasi', $log->properties['role']['ke']);

        $this->actingAs($super)->postJson(route('super-admin.akun.reset-password', $dir))->assertOk()->assertJsonStructure(['password']);
        $this->assertNull($dir->fresh()->password_changed_at);

        $this->actingAs($super)->postJson(route('super-admin.akun.toggle-active', $dir))->assertOk();
        $this->assertFalse($dir->fresh()->is_active);
        $this->assertTrue(AuditLog::where('action', 'akun.nonaktif')->where('subject_id', $dir->id)->exists());

        // role asesi tidak bisa diganti ke role staf lewat sini
        $asesi = $this->makeUserWithRole('asesi');
        $this->actingAs($super)->putJson(route('super-admin.akun.update', $asesi), [
            'name' => 'A', 'email' => $asesi->email, 'role' => 'admin',
        ])->assertOk();
        $this->assertSame('asesi', $asesi->fresh()->role);
    }

    public function test_tidak_bisa_mengubah_diri_sendiri_atau_super_admin_lain(): void
    {
        $super = $this->makeSuperAdmin();
        $lain  = $this->makeSuperAdmin();

        foreach ([$super, $lain] as $target) {
            $this->actingAs($super)->postJson(route('super-admin.akun.toggle-active', $target))->assertForbidden();
            $this->actingAs($super)->postJson(route('super-admin.akun.reset-password', $target))->assertForbidden();
            $this->actingAs($super)->post(route('super-admin.akun.impersonate', $target))->assertForbidden();
        }
        $this->assertTrue($lain->fresh()->is_active);
    }

    public function test_login_sebagai_direktur_tercatat_lalu_kembali(): void
    {
        $super = $this->makeSuperAdmin();
        $dir   = $this->makeUserWithRole('direktur');

        $this->actingAs($super)->post(route('super-admin.akun.impersonate', $dir))->assertRedirect(route('direktur.dashboard'));
        $this->assertAuthenticatedAs($dir);

        $log = AuditLog::where('action', 'impersonate.mulai')->first();
        $this->assertSame($dir->id, $log->user_id);
        $this->assertSame($super->id, $log->impersonator_id);

        // akun yang dipakai bukan super admin → halaman super admin tertutup
        $this->assertContains($this->get(route('super-admin.akun.index'))->status(), [302, 403]);

        $this->post(route('admin.asesi.impersonate.stop'))->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($super);
        $this->assertTrue(AuditLog::where('action', 'impersonate.selesai')->where('impersonator_id', $super->id)->exists());
    }

    public function test_login_sebagai_akun_nonaktif_tetap_bisa_kembali(): void
    {
        $super = $this->makeSuperAdmin();
        $dir   = $this->makeUserWithRole('direktur');
        $dir->forceFill(['is_active' => false])->save();

        $this->actingAs($super)->post(route('super-admin.akun.impersonate', $dir));
        $this->get(route('direktur.dashboard'))->assertOk();
        $this->post(route('admin.asesi.impersonate.stop'));
        $this->assertAuthenticatedAs($super);
    }

    // ── Audit ───────────────────────────────────────────────────────────

    public function test_audit_dari_aksi_yang_ada_dan_filter(): void
    {
        $admin = $this->makeAdmin();
        $a = $this->makeBatch(1, false)->first();

        $this->actingAs($admin)->postJson(route('admin.asesi.reset-password', $a))->assertOk();
        $log = AuditLog::where('action', 'password.reset_asesi')->first();
        $this->assertSame($admin->id, $log->user_id);
        $this->assertSame($a->user_id, $log->subject_id);
        $this->assertNotNull($log->ip);

        $super = $this->makeSuperAdmin();
        $this->actingAs($super)->get(route('super-admin.audit.index', ['action' => 'password.reset_asesi']))
            ->assertOk()->assertSee('Reset password asesi')->assertSee($a->full_name);
        $this->actingAs($super)->get(route('super-admin.audit.index', ['action' => 'akun.buat']))
            ->assertOk()->assertDontSee($a->full_name);
    }

    public function test_gagal_tulis_audit_tidak_menggagalkan_aksi(): void
    {
        Schema::drop('audit_logs');
        AuditLogger::log('akun.ubah', null, 'x');   // tidak melempar exception
        $this->assertTrue(true);
    }
}

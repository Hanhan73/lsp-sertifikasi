<?php

namespace Tests\Feature\SuperAdmin;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesPraAsesmenFixtures;
use Tests\TestCase;

class KoreksiHttpTest extends TestCase
{
    use RefreshDatabase, MakesPraAsesmenFixtures;

    private function super(): User
    {
        $u = $this->makeAdmin();
        $u->forceFill(['is_super_admin' => true])->save();

        return $u;
    }

    public function test_admin_biasa_403(): void
    {
        $a = $this->makeBatch(1, false, 'pra_asesmen_started')->first();
        $admin = $this->makeAdmin();

        $this->actingAs($admin)->get(route('super-admin.koreksi.index'))->assertForbidden();
        $this->actingAs($admin)->get(route('super-admin.koreksi.asesi', $a))->assertForbidden();
        $this->actingAs($admin)->postJson(route('super-admin.koreksi.jalankan'), [
            'aksi' => 'jenis_mandiri', 'asesmen_id' => $a->id, 'alasan' => 'alasan yang panjang',
        ])->assertForbidden();
        $this->assertTrue($a->fresh()->is_collective);
    }

    public function test_cari_dan_buka_halaman(): void
    {
        $a = $this->makeBatch(1, false, 'pra_asesmen_started')->first();
        $schedule = $this->makeScheduleFor($this->makeBatch(1, false, 'verified'));
        $super = $this->super();

        $this->actingAs($super)->get(route('super-admin.koreksi.index', ['q' => 'Peserta 1']))
            ->assertOk()->assertSee($a->full_name);
        $this->actingAs($super)->get(route('super-admin.koreksi.asesi', $a))
            ->assertOk()->assertSee('Ganti skema')->assertSee('Jadikan mandiri');
        $this->actingAs($super)->get(route('super-admin.koreksi.jadwal', $schedule))
            ->assertOk()->assertSee('Batalkan jadwal');
    }

    public function test_pratinjau_json(): void
    {
        $a = $this->makeBatch(1, false, 'pra_asesmen_started')->first();

        $this->actingAs($this->super())->postJson(route('super-admin.koreksi.pratinjau'), [
            'aksi' => 'skema', 'asesmen_id' => $a->id, 'skema_id' => $a->skema_id,
        ])->assertOk()->assertJson(['boleh' => false])->assertJsonPath('tolak.0', fn ($t) => str_contains($t, 'Tidak ada perubahan'));
    }

    public function test_jalankan_tanpa_alasan_422(): void
    {
        $a = $this->makeBatch(1, false, 'pra_asesmen_started')->first();

        $this->actingAs($this->super())->postJson(route('super-admin.koreksi.jalankan'), [
            'aksi' => 'jenis_mandiri', 'asesmen_id' => $a->id, 'alasan' => 'pendek',
        ])->assertStatus(422)->assertJsonValidationErrors('alasan');
        $this->assertTrue($a->fresh()->is_collective);
    }

    public function test_jalankan_skema_via_http(): void
    {
        $a = $this->makeBatch(1, false, 'pra_asesmen_started')->first();
        $baru = $this->makeSkemaWithElemens();

        $this->actingAs($this->super())->postJson(route('super-admin.koreksi.jalankan'), [
            'aksi' => 'skema', 'asesmen_id' => $a->id, 'skema_id' => $baru->id, 'alasan' => 'Salah pilih skema saat daftar',
        ])->assertOk()->assertJson(['success' => true]);

        $this->assertSame($baru->id, $a->fresh()->skema_id);
    }

    public function test_jalankan_yang_ditolak_mengembalikan_422(): void
    {
        $a = $this->makeBatch(1, false, 'pra_asesmen_started')->first();

        $this->actingAs($this->super())->postJson(route('super-admin.koreksi.jalankan'), [
            'aksi' => 'skema', 'asesmen_id' => $a->id, 'skema_id' => $a->skema_id, 'alasan' => 'alasan yang panjang',
        ])->assertStatus(422)->assertJson(['success' => false]);
    }

    public function test_aksi_tidak_dikenal_422(): void
    {
        $this->actingAs($this->super())->postJson(route('super-admin.koreksi.jalankan'), [
            'aksi' => 'hapus_semua', 'alasan' => 'alasan yang panjang',
        ])->assertStatus(422);
    }

    public function test_sidebar_ada_koreksi_data(): void
    {
        $this->actingAs($this->super())->get(route('admin.dashboard'))->assertSee('Koreksi Data');
        $this->actingAs($this->makeAdmin())->get(route('admin.dashboard'))->assertDontSee('Koreksi Data');
    }
}

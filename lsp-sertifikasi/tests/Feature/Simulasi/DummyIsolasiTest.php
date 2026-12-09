<?php

namespace Tests\Feature\Simulasi;

use App\Models\Asesmen;
use App\Models\Schedule;
use App\Models\SkHasilUjikom;
use App\Services\DummyCheckpointService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Data dummy hanya untuk demo: tidak boleh masuk SK, honor, tagihan, maupun Direktur. */
class DummyIsolasiTest extends TestCase
{
    use RefreshDatabase, SimulasiTestHelpers;

    private function dummyDiases(): Asesmen
    {
        $this->makeDummyAccounts();

        return app(DummyCheckpointService::class)
            ->lompat('kolektif', 'diases', $this->makeSkemaWithElemens()->id, $this->makeAdmin());
    }

    public function test_jadwal_dummy_tidak_siap_honor(): void
    {
        $a = $this->dummyDiases();

        $this->assertTrue(Schedule::whereKey($a->schedule_id)->exists());
        $this->assertFalse(Schedule::siapHonor()->whereKey($a->schedule_id)->exists());

        $this->actingAs($this->makeUserWithRole('bendahara'))
            ->get(route('bendahara.honor.index'))
            ->assertOk()->assertDontSee('Asesor Dummy');
    }

    public function test_batch_dummy_tidak_bisa_dibuatkan_sk(): void
    {
        $a     = $this->dummyDiases();
        $admin = $this->makeAdmin();

        $this->actingAs($admin)->get(route('admin.sk-ujikom.index'))
            ->assertOk()->assertDontSee($a->collective_batch_id);
        $this->actingAs($admin)->get(route('admin.sk-ujikom.create', $a->collective_batch_id))
            ->assertForbidden();
        $this->actingAs($admin)->post(route('admin.sk-ujikom.store'), [
            'collective_batch_id' => $a->collective_batch_id, 'nomor_sk' => '1/SK/2026',
            'tanggal_pleno' => today()->toDateString(), 'tempat_dikeluarkan' => 'Bandung',
        ])->assertForbidden();

        $this->assertSame(0, SkHasilUjikom::count());
        $this->assertSame('assessed', $a->fresh()->status);
    }

    public function test_jadwal_dummy_tidak_masuk_direktur(): void
    {
        $this->makeDummyAccounts();
        $skema = $this->makeSkemaWithElemens();
        $a = app(DummyCheckpointService::class)->lompat('kolektif', 'terjadwal', $skema->id, $this->makeAdmin());
        $schedule = $a->schedule;
        $schedule->update(['approval_status' => 'pending_approval', 'approved_at' => null, 'approved_by' => null]);

        $direktur = $this->makeUserWithRole('direktur');
        $this->actingAs($direktur)->get(route('direktur.schedules.index'))
            ->assertOk()->assertDontSee('Simulasi');
        $this->actingAs($direktur)->get(route('direktur.schedules.show', $schedule))->assertNotFound();
        $this->actingAs($direktur)->post(route('direktur.schedules.approve', $schedule))->assertForbidden();

        $this->assertNull($schedule->fresh()->sk_number);
        $this->assertSame('pending_approval', $schedule->fresh()->approval_status);
    }

    public function test_batch_dummy_tidak_bisa_ditagihkan(): void
    {
        $a = $this->dummyDiases();
        $bendahara = $this->makeUserWithRole('bendahara');

        $this->actingAs($bendahara)->get(route('bendahara.payments.kolektif'))
            ->assertOk()->assertDontSee($a->tuk->name);
        $this->actingAs($bendahara)->post(route('bendahara.payments.kolektif.invoice.store'), [
            'batch_ids' => [$a->collective_batch_id], 'tuk_id' => $a->tuk_id,
            'recipient_name' => 'X', 'items' => [['skema_id' => $a->skema_id, 'skema_name' => 'S', 'jumlah' => 1, 'harga_satuan' => 1000]],
        ])->assertStatus(422);
        $this->assertSame(0, \App\Models\Invoice::count());
    }

    public function test_data_riil_tetap_tampil(): void
    {
        $this->dummyDiases();
        $batch = $this->makeBatch(1, false);
        [, $asesor] = $this->makeAsesorUser();
        $schedule = $this->makeScheduleFor($batch, $asesor);
        \App\Models\BeritaAcara::create(['schedule_id' => $schedule->id, 'tanggal_pelaksanaan' => today(), 'dibuat_oleh' => $this->makeAdmin()->id]);

        $this->assertTrue(Schedule::siapHonor()->whereKey($schedule->id)->exists());
        $this->actingAs($this->makeAdmin())->get(route('admin.sk-ujikom.index'))
            ->assertOk()->assertSee($batch->first()->collective_batch_id);
    }
}

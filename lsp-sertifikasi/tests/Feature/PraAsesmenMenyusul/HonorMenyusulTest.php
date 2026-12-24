<?php

namespace Tests\Feature\PraAsesmenMenyusul;

use App\Models\HonorPayment;
use App\Models\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesPraAsesmenFixtures;
use Tests\TestCase;

class HonorMenyusulTest extends TestCase
{
    use RefreshDatabase, MakesPraAsesmenFixtures;

    private function schedule(bool $menyusul, string $approval = 'approved'): array
    {
        [, $asesor] = $this->makeAsesorUser();
        $batch      = $this->makeBatch(3, $menyusul, 'pra_asesmen_started');
        $schedule   = $this->makeScheduleFor($batch, $asesor);
        $schedule->update(['approval_status' => $approval, 'assessment_date' => today()->subDays(2)]);

        return [$schedule->fresh(), $asesor];
    }

    public function test_jadwal_menyusul_tanpa_berita_acara_siap_honor(): void
    {
        [$schedule] = $this->schedule(true);

        $this->assertTrue(Schedule::siapHonor()->whereKey($schedule->id)->exists());
    }

    public function test_jadwal_biasa_tanpa_berita_acara_belum_siap_honor(): void
    {
        [$schedule] = $this->schedule(false);

        $this->assertFalse(Schedule::siapHonor()->whereKey($schedule->id)->exists());
    }

    public function test_jadwal_menyusul_belum_disetujui_belum_siap_honor(): void
    {
        [$schedule] = $this->schedule(true, 'pending_approval');

        $this->assertFalse(Schedule::siapHonor()->whereKey($schedule->id)->exists());
    }

    public function test_bendahara_melihat_dan_membuat_kwitansi_jadwal_menyusul(): void
    {
        $this->seed(\Database\Seeders\ChartOfAccountSeeder::class); // kwitansi wajib berjurnal
        [$schedule, $asesor] = $this->schedule(true);
        $bendahara = $this->makeUserWithRole('bendahara');

        $this->actingAs($bendahara)->get(route('bendahara.honor.index'))
            ->assertOk()->assertSee($asesor->nama);

        $this->actingAs($bendahara)->get(route('bendahara.honor.show', $asesor))
            ->assertOk()->assertSee('Pra-asesmen menyusul')
            ->assertSee('id="jadwal_' . $schedule->id . '"', false);

        $this->actingAs($bendahara)
            ->post(route('bendahara.honor.store', $asesor), [
                'schedule_ids'  => [$schedule->id],
                'honor_amounts' => [$schedule->id => '100000'],
            ])->assertRedirect();

        $honor = HonorPayment::where('asesor_id', $asesor->id)->with('details')->first();
        $this->assertNotNull($honor);
        $this->assertSame(3, (int) $honor->details->first()->jumlah_asesi);
        $this->assertSame(300000, (int) $honor->total);

        // Sudah dikwitansikan → tidak muncul lagi (tidak bisa dibayar dua kali)
        $this->actingAs($bendahara)->get(route('bendahara.honor.show', $asesor))
            ->assertOk()->assertDontSee('id="jadwal_' . $schedule->id . '"', false);
    }

    private function schedulePayload(array $asesmenIds, string $date): array
    {
        return [
            'asesmen_ids'     => $asesmenIds,
            'tuk_id'          => \App\Models\Asesmen::find($asesmenIds[0])->tuk_id,
            'assessment_date' => $date,
            'start_time'      => '08:00',
            'end_time'        => '16:00',
            'location_type'   => 'offline',
            'location'        => 'PT JISS',
        ];
    }

    public function test_admin_boleh_jadwal_tanggal_lampau_untuk_batch_menyusul(): void
    {
        $batch = $this->makeBatch(2, true, 'pra_asesmen_started');

        $this->actingAs($this->makeAdmin())
            ->post(route('admin.schedules.store'), $this->schedulePayload($batch->pluck('id')->all(), today()->subDays(3)->toDateString()))
            ->assertSessionHasNoErrors();

        $this->assertNotNull($batch->first()->fresh()->schedule_id);
    }

    public function test_tanggal_lampau_ditolak_untuk_batch_biasa(): void
    {
        $batch = $this->makeBatch(1, false, 'pra_asesmen_started');
        $this->submitDocs($batch->first());

        $this->actingAs($this->makeAdmin())
            ->post(route('admin.schedules.store'), $this->schedulePayload($batch->pluck('id')->all(), today()->subDays(3)->toDateString()))
            ->assertSessionHasErrors('assessment_date');

        $this->assertNull($batch->first()->fresh()->schedule_id);
    }
}

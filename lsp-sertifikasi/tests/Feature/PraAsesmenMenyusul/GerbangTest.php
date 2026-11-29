<?php

namespace Tests\Feature\PraAsesmenMenyusul;

use App\Models\Asesmen;
use App\Models\BeritaAcara;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesPraAsesmenFixtures;
use Tests\TestCase;

class GerbangTest extends TestCase
{
    use RefreshDatabase, MakesPraAsesmenFixtures;

    private const SIG = 'data:image/png;base64,iVBORw0KGgo=';

    public function test_admin_can_start_flagged_batch_from_registered(): void
    {
        $batch = $this->makeBatch(2, true, 'registered');

        $this->actingAs($this->makeAdmin())
            ->post(route('admin.praasesmen.batch.process'), ['batch_id' => $batch->first()->collective_batch_id]);

        $batch->each(fn($a) => $this->assertSame('pra_asesmen_started', $a->fresh()->status));
    }

    public function test_admin_cannot_start_normal_batch_from_registered(): void
    {
        $batch = $this->makeBatch(2, false, 'registered');

        $this->actingAs($this->makeAdmin())
            ->post(route('admin.praasesmen.batch.process'), ['batch_id' => $batch->first()->collective_batch_id]);

        $batch->each(fn($a) => $this->assertSame('registered', $a->fresh()->status));
    }

    public function test_flagged_asesmen_is_ready_to_schedule(): void
    {
        $batch = $this->makeBatch(2, true, 'pra_asesmen_started');

        $this->actingAs($this->makeAdmin())->post(route('admin.schedules.store'), [
            'asesmen_ids'     => $batch->pluck('id')->all(),
            'tuk_id'          => $batch->first()->tuk_id,
            'assessment_date' => today()->toDateString(),
            'start_time'      => '08:00',
            'end_time'        => '16:00',
            'location_type'   => 'offline',
            'location'        => 'Ruang Uji',
        ])->assertSessionHas('success');

        $batch->each(fn($a) => $this->assertNotNull($a->fresh()->schedule_id));
    }

    public function test_normal_asesmen_without_documents_is_not_ready_to_schedule(): void
    {
        $batch = $this->makeBatch(1, false, 'pra_asesmen_started');

        $this->actingAs($this->makeAdmin())->post(route('admin.schedules.store'), [
            'asesmen_ids'     => $batch->pluck('id')->all(),
            'tuk_id'          => $batch->first()->tuk_id,
            'assessment_date' => today()->toDateString(),
            'start_time'      => '08:00',
            'end_time'        => '16:00',
            'location_type'   => 'offline',
            'location'        => 'Ruang Uji',
        ])->assertSessionHas('error');

        $this->assertNull($batch->first()->fresh()->schedule_id);
    }

    public function test_asesor_can_start_flagged_asesmen_without_documents(): void
    {
        [$user, $asesor] = $this->makeAsesorUser();
        $batch    = $this->makeBatch(2, true, 'scheduled');
        $schedule = $this->makeScheduleFor($batch, $asesor);

        $this->actingAs($user)->postJson(route('asesor.schedule.mulai', $schedule))->assertOk();

        $batch->each(fn($a) => $this->assertSame('asesmen_started', $a->fresh()->status));
    }

    public function test_asesor_can_start_single_flagged_asesmen(): void
    {
        [$user, $asesor] = $this->makeAsesorUser();
        $batch    = $this->makeBatch(1, true, 'scheduled');
        $schedule = $this->makeScheduleFor($batch, $asesor);

        $this->actingAs($user)
            ->postJson(route('asesor.schedule.asesi.mulai', [$schedule, $batch->first()]))
            ->assertOk();

        $this->assertSame('asesmen_started', $batch->first()->fresh()->status);
    }

    public function test_sign_berita_acara_mixed_schedule_checks_only_unflagged(): void
    {
        [$user, $asesor] = $this->makeAsesorUser();
        $skema    = $this->makeSkemaWithElemens();
        $menyusul = $this->makeBatch(1, true, 'scheduled', $skema)->first();
        $normal   = $this->makeBatch(1, false, 'scheduled', $skema)->first();
        $schedule = $this->makeScheduleFor(collect([$menyusul, $normal]), $asesor);
        $ba = BeritaAcara::create([
            'schedule_id'         => $schedule->id,
            'tanggal_pelaksanaan' => today(),
            'dibuat_oleh'         => $user->id,
        ]);

        $this->actingAs($user)->post(route('asesor.jadwal.berita-acara.sign', $schedule), ['signature' => self::SIG]);
        $this->assertNull($ba->fresh()->signed_at);

        $this->submitDocs($normal);
        $this->actingAs($user)->post(route('asesor.jadwal.berita-acara.sign', $schedule->fresh()), ['signature' => self::SIG]);
        $this->assertNotNull($ba->fresh()->signed_at);
    }

    public function test_turning_flag_off_blocks_asesor_again(): void
    {
        [$user, $asesor] = $this->makeAsesorUser();
        $batch    = $this->makeBatch(1, true, 'scheduled');
        $schedule = $this->makeScheduleFor($batch, $asesor);

        Asesmen::setPraAsesmenMenyusulForBatch($batch->first()->collective_batch_id, false);

        $this->actingAs($user)->postJson(route('asesor.schedule.mulai', $schedule))->assertStatus(422);
        $this->assertSame('scheduled', $batch->first()->fresh()->status);
    }
}

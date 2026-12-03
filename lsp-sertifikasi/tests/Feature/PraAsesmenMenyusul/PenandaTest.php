<?php

namespace Tests\Feature\PraAsesmenMenyusul;

use App\Models\Asesmen;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesPraAsesmenFixtures;
use Tests\TestCase;

class PenandaTest extends TestCase
{
    use RefreshDatabase, MakesPraAsesmenFixtures;

    private function registrationPayload(int $skemaId, array $overrides = []): array
    {
        return array_merge([
            'batch_name'     => 'JISS',
            'participants'   => [
                ['name' => 'Ani Peserta', 'email' => 'ani.peserta@example.test'],
                ['name' => 'Budi Peserta', 'email' => 'budi.peserta@example.test'],
            ],
            'skema_id'       => $skemaId,
            'payment_phases' => 'single',
            'preferred_date' => now()->addDays(3)->toDateString(),
            'training_flag'  => 0,
        ], $overrides);
    }

    public function test_tuk_can_register_batch_with_flag(): void
    {
        $tukUser = $this->makeUserWithRole('tuk');
        $this->makeTuk($tukUser);
        $skema = $this->makeSkemaWithElemens();

        $this->actingAs($tukUser)
            ->post(route('tuk.collective.store'), $this->registrationPayload($skema->id, ['pra_asesmen_menyusul' => 1]));

        $asesmens = Asesmen::where('skema_id', $skema->id)->get();
        $this->assertCount(2, $asesmens);
        $asesmens->each(fn($a) => $this->assertTrue($a->isPraAsesmenMenyusul()));
    }

    public function test_tuk_registration_without_flag_stays_normal(): void
    {
        $tukUser = $this->makeUserWithRole('tuk');
        $this->makeTuk($tukUser);
        $skema = $this->makeSkemaWithElemens();

        $this->actingAs($tukUser)->post(route('tuk.collective.store'), $this->registrationPayload($skema->id));

        $asesmens = Asesmen::where('skema_id', $skema->id)->get();
        $this->assertCount(2, $asesmens);
        $asesmens->each(fn($a) => $this->assertFalse($a->isPraAsesmenMenyusul()));
    }

    public function test_added_participant_inherits_flag(): void
    {
        $tukUser = $this->makeUserWithRole('tuk');
        $tuk     = $this->makeTuk($tukUser);
        $batch   = $this->makeBatch(1, true, 'registered', null, $tuk);
        $batchId = $batch->first()->collective_batch_id;

        $this->actingAs($tukUser)->post(route('tuk.batch.add-participant', $batchId), [
            'name'  => 'Citra Baru',
            'email' => 'citra.baru@example.test',
        ]);

        $baru = Asesmen::where('collective_batch_id', $batchId)->where('full_name', 'Citra Baru')->first();
        $this->assertNotNull($baru);
        $this->assertTrue($baru->isPraAsesmenMenyusul());
    }

    public function test_admin_can_toggle_flag(): void
    {
        $batch   = $this->makeBatch(2, false);
        $batchId = $batch->first()->collective_batch_id;
        $admin   = $this->makeAdmin();

        $this->actingAs($admin)->patch(route('admin.asesi.batch.toggle-menyusul', $batchId), ['value' => 1]);
        $batch->each(fn($a) => $this->assertTrue($a->fresh()->isPraAsesmenMenyusul()));

        $this->actingAs($admin)->patch(route('admin.asesi.batch.toggle-menyusul', $batchId), ['value' => 0]);
        $batch->each(fn($a) => $this->assertFalse($a->fresh()->isPraAsesmenMenyusul()));
    }

    public function test_non_admin_cannot_toggle_flag(): void
    {
        $batch   = $this->makeBatch(1, false);
        $batchId = $batch->first()->collective_batch_id;

        $response = $this->actingAs($this->makeUserWithRole('tuk'))
            ->patch(route('admin.asesi.batch.toggle-menyusul', $batchId), ['value' => 1]);

        $this->assertContains($response->status(), [302, 403]);
        $this->assertFalse($batch->first()->fresh()->isPraAsesmenMenyusul());
    }

    public function test_batch_show_displays_pengingat(): void
    {
        $batch = $this->makeBatch(2, true, 'pra_asesmen_started');

        $this->actingAs($this->makeAdmin())
            ->get(route('admin.asesi.batch.show', $batch->first()->collective_batch_id))
            ->assertOk()
            ->assertSee('Pra-asesmen menyusul')
            ->assertSee('Dokumen menyusul');
    }

    public function test_praasesmen_index_lists_flagged_registered_batch(): void
    {
        $batch = $this->makeBatch(2, true, 'registered');

        $this->actingAs($this->makeAdmin())
            ->get(route('admin.praasesmen.index'))
            ->assertOk()
            ->assertSee($batch->first()->collective_batch_id)
            ->assertSee('Pra-asesmen menyusul');
    }

    public function test_started_batch_with_late_participants_can_start_the_rest(): void
    {
        $skema   = $this->makeSkemaWithElemens();
        $tuk     = $this->makeTuk();
        $started = $this->makeBatch(2, true, 'pra_asesmen_started', $skema, $tuk);
        $batchId = $started->first()->collective_batch_id;
        $telat   = $this->makeBatch(1, true, 'registered', $skema, $tuk)->first();
        $telat->update(['collective_batch_id' => $batchId]);
        $admin   = $this->makeAdmin();

        $this->actingAs($admin)->get(route('admin.asesi.batch.show', $batchId))
            ->assertOk()
            ->assertSee('1 peserta belum dimulai');

        $this->actingAs($admin)->post(route('admin.praasesmen.batch.process'), ['batch_id' => $batchId]);

        $this->assertSame('pra_asesmen_started', $telat->fresh()->status);
        $this->actingAs($admin)->get(route('admin.asesi.batch.show', $batchId))
            ->assertOk()
            ->assertDontSee('peserta belum dimulai');
    }

    public function test_flagged_registered_batch_shows_start_button(): void
    {
        $batch = $this->makeBatch(2, true, 'registered');

        $this->actingAs($this->makeAdmin())
            ->get(route('admin.asesi.batch.show', $batch->first()->collective_batch_id))
            ->assertOk()
            ->assertSee('Mulai Asesmen Batch');
    }
}

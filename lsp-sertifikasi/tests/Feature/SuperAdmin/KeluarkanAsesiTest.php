<?php

namespace Tests\Feature\SuperAdmin;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesPraAsesmenFixtures;
use Tests\TestCase;

class KeluarkanAsesiTest extends TestCase
{
    use RefreshDatabase, MakesPraAsesmenFixtures;

    public function test_tombol_keluarkan_lama_tetap_bekerja(): void
    {
        $batch = $this->makeBatch(2, false, 'verified');
        $schedule = $this->makeScheduleFor($batch);
        $a = $batch->first()->fresh();

        $this->actingAs($this->makeAdmin())
            ->postJson(route('admin.schedules.keluarkan-asesi', [$schedule, $a]), ['alasan' => 'Salah masuk jadwal'])
            ->assertOk()->assertJson(['success' => true]);

        $a->refresh();
        $this->assertNull($a->schedule_id);
        $this->assertSame('verified', $a->status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'koreksi.keluarkan_jadwal', 'subject_id' => $a->id]);
    }

    public function test_keluarkan_ditolak_bila_sudah_ada_hasil(): void
    {
        $batch = $this->makeBatch(1, false, 'verified');
        $schedule = $this->makeScheduleFor($batch);
        $a = $batch->first()->fresh();
        $a->update(['result' => 'kompeten']);

        $this->actingAs($this->makeAdmin())
            ->postJson(route('admin.schedules.keluarkan-asesi', [$schedule, $a]), ['alasan' => 'Salah masuk jadwal'])
            ->assertStatus(422);

        $this->assertSame($schedule->id, $a->fresh()->schedule_id);
    }
}

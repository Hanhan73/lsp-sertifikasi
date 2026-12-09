<?php

namespace Tests\Feature\Simulasi;

use App\Models\Asesmen;
use App\Models\Schedule;
use App\Models\Tuk;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DummyScopeTest extends TestCase
{
    use RefreshDatabase, SimulasiTestHelpers;

    public function test_scopes_exclude_dummy_asesmen_and_schedule(): void
    {
        $d = $this->makeDummyAccounts();

        $dummyBatch = $this->makeBatch(1, false, 'registered', null, $d['tukModel']);
        $dummyBatch->first()->update(['user_id' => $d['kolektif']->id]);
        $dummySchedule = $this->makeScheduleFor($dummyBatch->map->fresh());

        $realBatch    = $this->makeBatch(1, false);
        $realSchedule = $this->makeScheduleFor($realBatch);

        $ids = Asesmen::bukanDummy()->pluck('id');
        $this->assertNotContains($dummyBatch->first()->id, $ids);
        $this->assertContains($realBatch->first()->id, $ids);
        $this->assertTrue($dummyBatch->first()->fresh()->isDummy());
        $this->assertFalse($realBatch->first()->fresh()->isDummy());

        $sids = Schedule::bukanDummy()->pluck('id');
        $this->assertNotContains($dummySchedule->id, $sids);
        $this->assertContains($realSchedule->id, $sids);
        $this->assertTrue($dummySchedule->isDummy());
    }
}

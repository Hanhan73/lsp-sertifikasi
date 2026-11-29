<?php

namespace Tests\Feature\PraAsesmenMenyusul;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesPraAsesmenFixtures;
use Tests\TestCase;

/**
 * Peserta batch "pra-asesmen menyusul" tanpa biodata tetap harus bisa
 * login dan membuka halaman asesi pada hari asesmen.
 */
class AsesiHariAsesmenTest extends TestCase
{
    use RefreshDatabase, MakesPraAsesmenFixtures;

    public function test_asesi_without_biodata_can_open_dashboard_and_teori_intro(): void
    {
        [, $asesor] = $this->makeAsesorUser();
        $batch = $this->makeBatch(1, true, 'scheduled');
        $this->makeScheduleFor($batch, $asesor);
        $a = $batch->first();
        $a->update(['status' => 'asesmen_started']);

        $this->actingAs($a->user)->get(route('asesi.dashboard'))->assertOk();

        $intro = $this->actingAs($a->user)->get(route('asesi.soal.teori.intro'));
        $this->assertNotSame(500, $intro->status());
    }
}

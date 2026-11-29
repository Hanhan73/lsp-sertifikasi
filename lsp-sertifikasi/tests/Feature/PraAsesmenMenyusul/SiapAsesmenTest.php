<?php

namespace Tests\Feature\PraAsesmenMenyusul;

use App\Models\Asesmen;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesPraAsesmenFixtures;
use Tests\TestCase;

class SiapAsesmenTest extends TestCase
{
    use RefreshDatabase, MakesPraAsesmenFixtures;

    public function test_menyusul_asesmen_is_siap_without_documents(): void
    {
        $a = $this->makeBatch(1, true)->first();

        $this->assertTrue($a->isPraAsesmenMenyusul());
        $this->assertTrue($a->fresh()->isSiapAsesmen());
    }

    public function test_normal_asesmen_needs_apl02_and_frak01_submitted(): void
    {
        $a = $this->makeBatch(1, false)->first();
        $this->assertFalse($a->fresh()->isSiapAsesmen());

        $this->submitDocs($a);
        $this->assertTrue($a->fresh()->isSiapAsesmen());
    }

    public function test_schedule_siap_requires_every_asesmen(): void
    {
        $skema    = $this->makeSkemaWithElemens();
        $menyusul = $this->makeBatch(1, true, 'scheduled', $skema)->first();
        $normal   = $this->makeBatch(1, false, 'scheduled', $skema)->first();
        $schedule = $this->makeScheduleFor(collect([$menyusul, $normal]));

        $this->assertFalse($schedule->fresh()->isPraAsesmenSiap());

        $this->submitDocs($normal);
        $this->assertTrue($schedule->fresh()->isPraAsesmenSiap());
    }

    public function test_schedule_without_asesmen_is_not_siap(): void
    {
        $batch    = $this->makeBatch(1, true);
        $schedule = $this->makeScheduleFor($batch);
        $batch->first()->update(['schedule_id' => null]);

        $this->assertFalse($schedule->fresh()->isPraAsesmenSiap());
    }

    public function test_set_flag_for_batch_updates_all_rows(): void
    {
        $batch   = $this->makeBatch(3, false);
        $batchId = $batch->first()->collective_batch_id;

        $this->assertSame(3, Asesmen::setPraAsesmenMenyusulForBatch($batchId, true));
        $batch->each(fn($a) => $this->assertTrue($a->fresh()->isPraAsesmenMenyusul()));
    }

    public function test_status_dokumen_menyusul(): void
    {
        $a = $this->makeBatch(1, true)->first();
        $this->assertSame(['apl01' => false, 'apl02' => false, 'frak01' => false], $a->fresh()->statusDokumenMenyusul());

        $this->submitDocs($a);
        $this->assertSame(['apl01' => false, 'apl02' => true, 'frak01' => true], $a->fresh()->statusDokumenMenyusul());
    }
}

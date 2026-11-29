<?php

namespace Tests\Feature\PraAsesmenMenyusul;

use App\Models\Asesmen;
use App\Services\PraAsesmenLspService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesPraAsesmenFixtures;
use Tests\TestCase;

class PdfDiisiLspTest extends TestCase
{
    use RefreshDatabase, MakesPraAsesmenFixtures;

    /** @return array{apl01: string, apl02: string, frak01: string} */
    private function renderAll(Asesmen $a): array
    {
        $a->refresh()->load(['aplsatu', 'apldua', 'frak01']);

        $aplsatu = $a->aplsatu->load(['buktiKelengkapan', 'asesmen.skema.unitKompetensis', 'asesmen.tuk']);
        $apldua  = $a->apldua->load(['asesmen.skema.unitKompetensis.elemens.kuks', 'asesmen.schedule.asesor', 'jawabans']);
        $frak01  = $a->frak01->load(['asesmen.skema', 'asesmen.tuk', 'asesmen.schedule.asesor']);

        return [
            'apl01'  => view('pdf.aplsatu', ['aplsatu' => $aplsatu, 'asesmen' => $aplsatu->asesmen])->render(),
            'apl02'  => view('pdf.apldua', ['apldua' => $apldua, 'asesmen' => $apldua->asesmen])->render(),
            'frak01' => view('pdf.frak01', ['frak01' => $frak01, 'asesmen' => $frak01->asesmen])->render(),
        ];
    }

    public function test_documents_filled_by_lsp_without_signature_show_text(): void
    {
        $a = $this->makeBatch(1, true)->first();
        app(PraAsesmenLspService::class)->fillAll($a, $this->makeAdmin(), ['birth_date' => '1990-05-01']);

        foreach ($this->renderAll($a) as $doc => $html) {
            $this->assertStringContainsString('Diisi oleh LSP', $html, "PDF {$doc} tidak memuat keterangan");
        }
    }

    public function test_documents_filled_by_lsp_with_signature_keep_note(): void
    {
        $a = $this->makeBatch(1, true)->first();
        $a->user->update(['signature' => 'iVBORw0KGgoAAAA']);
        app(PraAsesmenLspService::class)->fillAll($a->fresh(), $this->makeAdmin(), ['birth_date' => '1990-05-01']);

        foreach ($this->renderAll($a) as $doc => $html) {
            $this->assertStringContainsString('Diisi oleh LSP', $html, "PDF {$doc} tidak memuat catatan");
            $this->assertStringContainsString('iVBORw0KGgoAAAA', $html, "PDF {$doc} tidak memuat TTD");
        }
    }

    public function test_regular_documents_do_not_show_text(): void
    {
        $a = $this->makeBatch(1, true)->first();
        app(PraAsesmenLspService::class)->fillAll($a, $this->makeAdmin(), ['birth_date' => '1990-05-01']);
        $a->refresh();
        foreach ([$a->aplsatu, $a->apldua, $a->frak01] as $doc) {
            $doc->update(['diisi_oleh_lsp' => false, 'diisi_oleh' => null]);
        }

        foreach ($this->renderAll($a) as $doc => $html) {
            $this->assertStringNotContainsString('Diisi oleh LSP', $html, "PDF {$doc} seharusnya tanpa keterangan");
        }
    }
}

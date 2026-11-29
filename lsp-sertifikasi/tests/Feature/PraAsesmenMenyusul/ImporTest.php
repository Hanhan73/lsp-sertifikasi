<?php

namespace Tests\Feature\PraAsesmenMenyusul;

use App\Imports\PraAsesmenMenyusulRowParser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\Concerns\MakesPraAsesmenFixtures;
use Tests\TestCase;

class ImporTest extends TestCase
{
    use RefreshDatabase, MakesPraAsesmenFixtures;

    private function xlsx(array $rows): UploadedFile
    {
        $sheet = (new Spreadsheet())->getActiveSheet();
        $sheet->fromArray(PraAsesmenMenyusulRowParser::HEADERS, null, 'A1');
        foreach ($rows as $i => $row) {
            $ordered = array_map(fn($h) => $row[$h] ?? null, PraAsesmenMenyusulRowParser::HEADERS);
            $sheet->fromArray($ordered, null, 'A' . ($i + 2));
        }
        $path = tempnam(sys_get_temp_dir(), 'imp') . '.xlsx';
        (new Xlsx($sheet->getParent()))->save($path);

        return new UploadedFile($path, 'impor.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    public function test_template_contains_all_batch_participants(): void
    {
        $batch   = $this->makeBatch(3, true);
        $batchId = $batch->first()->collective_batch_id;

        $response = $this->actingAs($this->makeAdmin())
            ->get(route('admin.pra-asesmen-menyusul.template', $batchId))
            ->assertOk();

        $path = $response->baseResponse->getFile()->getPathname();
        $sheet = IOFactory::load($path)->getActiveSheet();
        $this->assertSame(PraAsesmenMenyusulRowParser::HEADERS, $sheet->rangeToArray('A1:Q1')[0]);
        $this->assertSame(4, $sheet->getHighestDataRow());
        $this->assertEqualsCanonicalizing($batch->pluck('id')->all(), array_map('intval', array_column($sheet->rangeToArray('A2:A4'), 0)));
    }

    public function test_preview_then_confirm_fills_documents(): void
    {
        Storage::fake('private');
        $admin   = $this->makeAdmin();
        $batch   = $this->makeBatch(2, true);
        $lain    = $this->makeBatch(1, true)->first();
        $batchId = $batch->first()->collective_batch_id;

        $file = $this->xlsx([
            ['asesmen_id' => $batch[0]->id, 'nik' => '3201010101010001', 'tanggal_lahir' => '01/01/1990', 'jenis_kelamin' => 'L'],
            ['asesmen_id' => $batch[1]->id, 'nik' => '3201010101010002', 'tanggal_lahir' => '02/02/1991', 'jenis_kelamin' => 'P'],
            ['asesmen_id' => $lain->id, 'nik' => '3201010101010003', 'tanggal_lahir' => '03/03/1992'],
        ]);

        $preview = $this->actingAs($admin)
            ->post(route('admin.pra-asesmen-menyusul.preview', $batchId), ['file' => $file])
            ->assertOk()
            ->assertSee('bukan peserta batch ini');

        $token = $preview->viewData('token');
        $this->assertNotEmpty($token);

        $this->actingAs($admin)
            ->post(route('admin.pra-asesmen-menyusul.confirm', $batchId), ['token' => $token])
            ->assertRedirect(route('admin.asesi.batch.show', $batchId))
            ->assertSessionHas('success');

        foreach ($batch as $a) {
            $a->refresh()->load(['aplsatu', 'apldua', 'frak01']);
            $this->assertSame('submitted', $a->aplsatu?->status);
            $this->assertSame('submitted', $a->apldua?->status);
            $this->assertSame('submitted', $a->frak01?->status);
        }
        $this->assertSame('3201010101010002', $batch[1]->fresh()->nik);

        $lain->refresh();
        $this->assertNull($lain->nik);
        $this->assertNull($lain->aplsatu);
        Storage::disk('private')->assertDirectoryEmpty('tmp/pra-asesmen-menyusul');
    }

    public function test_duplicate_nik_rows_are_errors_and_others_still_processed(): void
    {
        Storage::fake('private');
        $admin   = $this->makeAdmin();
        $batch   = $this->makeBatch(4, true);
        $batchId = $batch->first()->collective_batch_id;
        $this->makeBatch(1, false)->first()->update(['nik' => '3201010101019999']);

        $file = $this->xlsx([
            ['asesmen_id' => $batch[0]->id, 'nik' => '3201010101019999', 'tanggal_lahir' => '01/01/1990'], // dipakai asesi lain
            ['asesmen_id' => $batch[1]->id, 'nik' => '3201010101010005', 'tanggal_lahir' => '01/01/1990'], // dobel di file
            ['asesmen_id' => $batch[2]->id, 'nik' => '3201010101010005', 'tanggal_lahir' => '01/01/1990'], // dobel di file
            ['asesmen_id' => $batch[3]->id, 'nik' => '3201010101010006', 'tanggal_lahir' => '01/01/1990'], // valid
        ]);

        $preview = $this->actingAs($admin)
            ->post(route('admin.pra-asesmen-menyusul.preview', $batchId), ['file' => $file])
            ->assertOk()
            ->assertSee('sudah dipakai');

        $this->actingAs($admin)
            ->post(route('admin.pra-asesmen-menyusul.confirm', $batchId), ['token' => $preview->viewData('token')])
            ->assertRedirect(route('admin.asesi.batch.show', $batchId));

        $this->assertSame('3201010101010006', $batch[3]->fresh()->nik);
        $this->assertNotNull($batch[3]->fresh()->apldua);
        foreach ([0, 1, 2] as $i) {
            $this->assertNull($batch[$i]->fresh()->nik);
            $this->assertNull($batch[$i]->fresh()->apldua);
        }
    }

    public function test_import_rejected_for_unflagged_batch(): void
    {
        $batch = $this->makeBatch(1, false);

        $this->actingAs($this->makeAdmin())
            ->post(route('admin.pra-asesmen-menyusul.preview', $batch->first()->collective_batch_id), [
                'file' => $this->xlsx([['asesmen_id' => $batch->first()->id]]),
            ])
            ->assertStatus(422);
    }

    public function test_confirm_with_unknown_token_fails(): void
    {
        Storage::fake('private');
        $batch = $this->makeBatch(1, true);

        $this->actingAs($this->makeAdmin())
            ->post(route('admin.pra-asesmen-menyusul.confirm', $batch->first()->collective_batch_id), [
                'token' => '00000000-0000-0000-0000-000000000000',
            ])
            ->assertSessionHas('error');
    }
}

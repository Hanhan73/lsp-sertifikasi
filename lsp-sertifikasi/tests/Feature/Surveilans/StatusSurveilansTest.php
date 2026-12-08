<?php

namespace Tests\Feature\Surveilans;

use App\Models\Asesmen;
use App\Services\SurveilansService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class StatusSurveilansTest extends TestCase
{
    use RefreshDatabase, SurveilansTestHelpers;

    public function test_certified_and_distributed_are_open(): void
    {
        foreach (['certified', 'certificate_distributed'] as $status) {
            $a = $this->makeScheduledBatch(1, $status)->first();
            $this->assertSame(Asesmen::SURVEILANS_OPEN, $a->statusSurveilans(), $status);
            $this->assertTrue($a->canFillSurveilans());
        }
    }

    public function test_rekomendasi_k_before_sk_is_locked_but_counted(): void
    {
        $a = $this->makeScheduledBatch(1, 'assessed')->first();
        $this->giveRekomendasi($a, 'K');
        $a = $a->fresh();

        $this->assertSame(Asesmen::SURVEILANS_LOCKED, $a->statusSurveilans());
        $this->assertTrue($a->isKompetenUntukSurveilans());
    }

    public function test_belum_ada_hasil_is_locked_not_counted(): void
    {
        $a = $this->makeScheduledBatch(1, 'scheduled')->first();

        $this->assertSame(Asesmen::SURVEILANS_LOCKED, $a->statusSurveilans());
        $this->assertFalse($a->isKompetenUntukSurveilans());
    }

    public function test_bk_is_hidden(): void
    {
        $viaResult = $this->makeScheduledBatch(1, 'assessed')->first();
        $viaResult->update(['result' => 'belum_kompeten']);

        $viaBa = $this->makeScheduledBatch(1, 'assessed')->first();
        $this->giveRekomendasi($viaBa, 'BK');

        $this->assertSame(Asesmen::SURVEILANS_HIDDEN, $viaResult->fresh()->statusSurveilans());
        $this->assertSame(Asesmen::SURVEILANS_HIDDEN, $viaBa->fresh()->statusSurveilans());
    }

    public function test_progress_counts_only_kompeten(): void
    {
        $batch = $this->makeScheduledBatch(4, 'certified');
        $batch[3]->update(['status' => 'assessed', 'result' => 'belum_kompeten']);
        app(SurveilansService::class)->save($batch[0]->fresh(), $this->validPayload());

        $asesmens = Asesmen::with(['surveilans', 'beritaAcaraAsesi'])->whereIn('id', $batch->pluck('id'))->get();

        $this->assertSame(['done' => 1, 'total' => 3], app(SurveilansService::class)->progress($asesmens));
    }

    public function test_save_stores_answers_summary_and_keeps_first_submitted_at(): void
    {
        $a       = $this->makeScheduledBatch(1, 'certified')->first();
        $service = app(SurveilansService::class);

        $first = $service->save($a, $this->validPayload());
        $this->assertSame('Bekerja di perusahaan swasta', $first->status_pekerjaan);
        $this->assertSame(4.5, $first->rata_penerapan); // (5+4+4+5+4+4+5+5)/8
        $this->assertSame(4.2, $first->rata_manfaat);
        $this->assertFalse($first->ada_kendala);
        $this->assertSame(['Komunikasi bisnis', 'Pengelolaan data dan informasi'], $first->jawab('kompetensi_ditingkatkan'));

        $this->travel(2)->days();
        $second = $service->save($a->fresh(), $this->validPayload(['relevansi' => 'Sangat relevan']));

        $this->assertSame($first->id, $second->id);
        $this->assertSame('Sangat relevan', $second->relevansi);
        $this->assertTrue($second->submitted_at->equalTo($first->submitted_at));
        $this->assertTrue($second->updated_at->greaterThan($first->submitted_at));
    }

    public function test_missing_regular_field_gets_general_message_not_likert_message(): void
    {
        $a = $this->makeScheduledBatch(1, 'certified')->first();
        $payload = $this->validPayload();
        unset($payload['jabatan']);
        $payload['penerapan'] = [5, 5, 5];

        try {
            app(SurveilansService::class)->save($a, $payload);
            $this->fail('Validasi seharusnya gagal');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertSame('Pertanyaan ini wajib dijawab.', $e->errors()['jabatan'][0]);
            $this->assertSame('Semua pernyataan wajib dinilai.', $e->errors()['penerapan'][0]);
        }
    }

    public function test_kendala_required_only_when_ada_kendala_ya(): void
    {
        $a = $this->makeScheduledBatch(1, 'certified')->first();

        try {
            app(SurveilansService::class)->save($a, $this->validPayload(['ada_kendala' => 'Ya', 'kendala' => '']));
            $this->fail('Seharusnya gagal validasi');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('kendala', $e->errors());
        }

        $ok = app(SurveilansService::class)->save($a, $this->validPayload(['ada_kendala' => 'Ya', 'kendala' => 'Aplikasi kantor berbeda.']));
        $this->assertTrue($ok->ada_kendala);
        $this->assertSame('Aplikasi kantor berbeda.', $ok->jawab('kendala'));
    }

    public function test_incomplete_likert_and_unaccepted_statement_rejected(): void
    {
        $a = $this->makeScheduledBatch(1, 'certified')->first();

        try {
            app(SurveilansService::class)->save($a, $this->validPayload(['penerapan' => [5, 4], 'pernyataan' => null]));
            $this->fail('Seharusnya gagal validasi');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('penerapan', $e->errors());
            $this->assertArrayHasKey('pernyataan', $e->errors());
        }
    }

    public function test_readonly_identity_comes_from_system(): void
    {
        $a = $this->makeScheduledBatch(1, 'certified')->first();

        $saved = app(SurveilansService::class)->save($a, $this->validPayload(['nama' => 'Nama Palsu']));

        $this->assertSame($a->full_name, $saved->jawab('nama'));
        $this->assertSame($a->skema->name, $saved->jawab('skema'));
        $this->assertSame(today()->format('Y-m-d'), $saved->jawab('tanggal_ujikom'));
        $this->assertSame('NO-123', $saved->jawab('no_sertifikat')); // belum ada di sistem → isian asesi
    }
}

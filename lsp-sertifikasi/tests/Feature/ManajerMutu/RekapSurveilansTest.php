<?php

namespace Tests\Feature\ManajerMutu;

use App\Models\Asesmen;
use App\Models\Schedule;
use App\Models\User;
use App\Services\RekapSurveilansService;
use App\Services\SurveilansExcelService;
use App\Services\SurveilansService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Tests\Feature\Surveilans\SurveilansTestHelpers;
use Tests\TestCase;

class RekapSurveilansTest extends TestCase
{
    use RefreshDatabase, SurveilansTestHelpers;

    private User $mutu;

    /** @var array<string, Asesmen> */
    private array $a = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->mutu = $this->makeUserWithRole('manajer_mutu');

        $svc   = app(SurveilansService::class);
        $batch = $this->makeScheduledBatch(4, 'certified');   // skema & TUK yang sama, terbuka
        [$sudah1, $sudah2, $belum, $bk] = $batch->all();

        $svc->save($sudah1, $this->validPayload(['ada_kendala' => 'Ya', 'kendala' => '=1+1', 'relevansi' => 'Sangat relevan']));
        $s2 = $svc->save($sudah2, $this->validPayload(['penerapan' => [3, 3, 3, 3, 3, 3, 3, 3], 'manfaat' => [3, 3, 3, 3, 3]]));
        $svc->verifikasi($s2, ['petugas_surveilans' => 'Budi', 'signature' => 'iVBORw0KGgo='], $this->makeAdmin());
        $bk->update(['result' => 'belum_kompeten']);

        // Kompeten (rekomendasi K) tapi formulir belum terbuka.
        $terkunci = $this->makeScheduledBatch(1, 'assessed')->first();
        $this->giveRekomendasi($terkunci, 'K');

        // Asesi dummy yang sudah mengisi: tidak boleh ikut dihitung.
        $dummy = $this->makeScheduledBatch(1, 'certified')->first();
        $dummy->user->forceFill(['is_dummy' => true])->save();
        $svc->save($dummy, $this->validPayload());

        // Skema lain, tahun lalu, sudah mengisi.
        $lain = $this->makeScheduledBatch(1, 'certified')->first();
        Schedule::whereKey($lain->schedule_id)->update(['assessment_date' => now()->subYear()->toDateString()]);
        $svc->save($lain, $this->validPayload());

        $this->a = compact('sudah1', 'sudah2', 'belum', 'bk', 'terkunci', 'dummy', 'lain');
        foreach ($this->a as $k => $v) {
            $this->a[$k] = $v->fresh();
        }
    }

    private function idSemua(array $filter = []): array
    {
        $rekap = app(RekapSurveilansService::class);

        return $rekap->asesmens(array_merge($rekap->filterKosong(), $filter))->pluck('id')->sort()->values()->all();
    }

    private function id(string ...$kunci): array
    {
        return collect($kunci)->map(fn($k) => $this->a[$k]->id)->sort()->values()->all();
    }

    public function test_angka_rekap_benar_tanpa_dummy_dan_belum_kompeten(): void
    {
        $this->assertSame($this->id('sudah1', 'sudah2', 'belum', 'terkunci', 'lain'), $this->idSemua());

        $res = $this->actingAs($this->mutu)->get(route('manajer-mutu.surveilans.index'))->assertOk();
        $r = $res->viewData('ringkas');

        $this->assertSame(5, $r['total']);
        $this->assertSame(3, $r['sudah']);
        $this->assertSame(2, $r['belum']);
        $this->assertSame(60.0, $r['persen_sudah']);
        $this->assertSame(1, $r['terverifikasi']);
        // penerapan: sudah1 4.5, sudah2 3, lain 4.5 → 4.0
        $this->assertSame(4.0, $r['rata_penerapan']);

        $relevansi = collect($r['jawaban'])->firstWhere('key', 'relevansi');
        $this->assertSame(config('surveilans.sections.3.questions.0.options'), array_column($relevansi['opsi'], 'label'), 'urutan label dari config');
        $this->assertSame(['jumlah' => 1, 'persen' => 33.3], array_intersect_key(collect($relevansi['opsi'])->firstWhere('label', 'Sangat relevan'), ['jumlah' => 0, 'persen' => 0]));
        $this->assertSame(2, collect($relevansi['opsi'])->firstWhere('label', 'Relevan')['jumlah']);

        $res->assertSee($this->a['terkunci']->full_name)->assertSee('Formulir belum terbuka')
            ->assertDontSee($this->a['dummy']->full_name)
            ->assertDontSee($this->a['bk']->full_name);
    }

    public function test_filter_berlaku_sama_di_kartu_tabel_dan_export(): void
    {
        $filter = ['tahun' => now()->year, 'pengisian' => 'sudah', 'verifikasi' => 'belum'];

        $res = $this->actingAs($this->mutu)->get(route('manajer-mutu.surveilans.index', $filter))->assertOk();
        $this->assertSame(1, $res->viewData('ringkas')['total']);
        $this->assertSame([$this->a['sudah1']->id], $res->viewData('asesmens')->pluck('id')->all());

        $this->assertSame($this->id('sudah1'), $this->idSemua($filter));
        $this->assertSame($this->id('lain'), $this->idSemua(['skema_id' => $this->a['lain']->skema_id]));
        $this->assertSame($this->id('lain'), $this->idSemua(['tuk_id' => $this->a['lain']->tuk_id]));
        $this->assertSame($this->id('belum', 'terkunci'), $this->idSemua(['pengisian' => 'belum']));
        $this->assertSame($this->id('sudah2'), $this->idSemua(['verifikasi' => 'terverifikasi']));

        // TUK: assigned_tuk_id didahulukan.
        $this->a['belum']->update(['assigned_tuk_id' => $this->a['lain']->tuk_id]);
        $this->assertSame($this->id('belum', 'lain'), $this->idSemua(['tuk_id' => $this->a['lain']->tuk_id]));

        // Export mengikuti filter yang sama.
        $res = $this->get(route('manajer-mutu.surveilans.export', $filter))->assertOk();
        $ss  = IOFactory::load($res->baseResponse->getFile()->getPathname());
        $this->assertSame(['Ringkasan', 'Detail Jawaban'], $ss->getSheetNames());
        $detail = $ss->getSheetByName('Detail Jawaban')->toArray();
        $this->assertCount(2, $detail, 'header + 1 asesi');
        $this->assertSame($this->a['sudah1']->full_name, $detail[1][1]);
        $ringkasan = collect($ss->getSheetByName('Ringkasan')->toArray())->keyBy(0);
        $this->assertEquals(1, $ringkasan['Total asesi kompeten'][1]);
        $this->assertEquals(1, $ringkasan['Sudah mengisi'][1]);
    }

    public function test_jawaban_berawalan_sama_dengan_disimpan_sebagai_teks(): void
    {
        $ss = new Spreadsheet();
        $ws = $ss->getActiveSheet();
        app(SurveilansExcelService::class)->tulisJawaban($ws, collect([$this->a['sudah1']->load('surveilans')]));

        $kolom = null;
        foreach ($ws->getRowIterator(1, 1)->current()->getCellIterator() as $cell) {
            if (str_starts_with((string) $cell->getValue(), '18.')) {
                $kolom = $cell->getColumn();
            }
        }
        $cell = $ws->getCell($kolom . '2');
        $this->assertSame('=1+1', $cell->getValue());
        $this->assertSame('s', $cell->getDataType(), 'teks, bukan formula');
    }

    public function test_kosong_tanpa_error_bagi_nol(): void
    {
        Asesmen::query()->delete();

        $res = $this->actingAs($this->mutu)->get(route('manajer-mutu.surveilans.index'))->assertOk()
            ->assertSee('Belum ada jawaban')->assertSee('Belum ada asesi kompeten');
        $r = $res->viewData('ringkas');
        $this->assertSame(0, $r['total']);
        $this->assertNull($r['persen_sudah']);
        $this->assertNull($r['rata_penerapan']);

        $this->get(route('manajer-mutu.surveilans.export'))->assertOk();
        $this->get(route('manajer-mutu.dashboard'))->assertOk()->assertSee('Belum ada asesi kompeten yang tercatat');
    }

    public function test_detail_pdf_hanya_baca_dan_tidak_bisa_verifikasi(): void
    {
        $sudah = $this->a['sudah1'];
        $this->actingAs($this->mutu)->get(route('manajer-mutu.surveilans.detail', $sudah))->assertOk()
            ->assertSee('Lebih percaya diri.')
            ->assertSee(route('manajer-mutu.surveilans.pdf', $sudah))
            ->assertDontSee('admin/surveilans', false)
            ->assertDontSee('Verifikasi & Tanda Tangani');
        $this->get(route('manajer-mutu.surveilans.pdf', $sudah))->assertOk();

        $this->get(route('manajer-mutu.surveilans.detail', $this->a['belum']))->assertNotFound();
        $this->get(route('manajer-mutu.surveilans.detail', $this->a['dummy']))->assertNotFound();

        // Route verifikasi admin tertutup untuk Manajer Mutu.
        $this->postJson(route('admin.surveilans.verifikasi', $sudah), ['petugas_surveilans' => 'X', 'signature' => 'iVBORw0KGgo='])
            ->assertForbidden();
        $this->get(route('admin.surveilans.detail', $sudah))->assertForbidden();
        $this->assertNull($sudah->surveilans->fresh()->diverifikasi_at);
    }

    public function test_role_lain_tidak_bisa_membuka_rekap(): void
    {
        foreach (['admin', 'asesi', 'asesor', 'direktur', 'manajer_sertifikasi'] as $role) {
            $u = $this->makeUserWithRole($role);
            $this->actingAs($u)->get(route('manajer-mutu.surveilans.index'))->assertForbidden();
            $this->actingAs($u)->get(route('manajer-mutu.surveilans.detail', $this->a['sudah1']))->assertForbidden();
            $this->actingAs($u)->get(route('manajer-mutu.surveilans.pdf', $this->a['sudah1']))->assertForbidden();
        }
    }
}

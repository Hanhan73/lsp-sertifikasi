<?php

namespace Tests\Feature\Surveilans;

use App\Models\SurveilansResponse;
use App\Services\SurveilansService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SurveilansHttpTest extends TestCase
{
    use RefreshDatabase, SurveilansTestHelpers;

    // ── Asesi ──────────────────────────────────────────────────────────────

    public function test_asesi_open_can_view_and_submit(): void
    {
        $a = $this->makeScheduledBatch(1, 'certified')->first();

        $this->actingAs($a->user)->get(route('asesi.surveilans'))
            ->assertOk()->assertSee('Kirim Jawaban')->assertSee($a->full_name);

        $this->actingAs($a->user)
            ->postJson(route('asesi.surveilans.submit'), $this->validPayload())
            ->assertOk()->assertJson(['success' => true]);

        $this->assertSame(1, SurveilansResponse::where('asesmen_id', $a->id)->count());
        $this->assertSame($a->user_id, SurveilansResponse::first()->asesi_id);

        // Setelah submit: status + tombol PDF & Edit
        $this->actingAs($a->user)->get(route('asesi.surveilans'))
            ->assertOk()->assertSee('Sudah diisi')->assertSee('Edit Jawaban')->assertSee('Unduh PDF');
        $this->actingAs($a->user)->get(route('asesi.surveilans', ['edit' => 1]))
            ->assertOk()->assertSee('Simpan Perubahan');
    }

    public function test_asesi_submit_validation_returns_422_with_errors(): void
    {
        $a = $this->makeScheduledBatch(1, 'certified')->first();

        $this->actingAs($a->user)
            ->postJson(route('asesi.surveilans.submit'), $this->validPayload(['ada_kendala' => 'Ya', 'kendala' => '']))
            ->assertStatus(422)->assertJsonPath('errors.kendala.0', 'Jelaskan kendala yang Anda alami.');
    }

    public function test_locked_asesi_sees_locked_form_and_cannot_submit(): void
    {
        $a = $this->makeScheduledBatch(1, 'assessed')->first();

        $this->actingAs($a->user)->get(route('asesi.surveilans'))
            ->assertOk()->assertSee(config('surveilans.pesan_terkunci'))->assertDontSee('Kirim Jawaban');

        $this->actingAs($a->user)
            ->postJson(route('asesi.surveilans.submit'), $this->validPayload())
            ->assertStatus(403);
        $this->assertSame(0, SurveilansResponse::count());
    }

    public function test_bk_asesi_gets_404_and_no_item_on_schedule_page(): void
    {
        $a = $this->makeScheduledBatch(1, 'assessed')->first();
        $a->update(['result' => 'belum_kompeten']);

        $this->actingAs($a->user)->get(route('asesi.surveilans'))->assertNotFound();
        $this->actingAs($a->user)->get(route('asesi.schedule'))->assertOk()->assertDontSee('Surveilans');
    }

    public function test_schedule_page_shows_locked_item_then_open_item(): void
    {
        $a = $this->makeScheduledBatch(1, 'assessed')->first();

        $this->actingAs($a->user)->get(route('asesi.schedule'))
            ->assertOk()->assertSee('Surveilans')->assertSee('Terkunci');

        $a->update(['status' => 'certificate_distributed']);
        $this->actingAs($a->user)->get(route('asesi.schedule'))
            ->assertOk()->assertSee('Isi Sekarang');
    }

    public function test_asesi_pdf_after_submit(): void
    {
        $a = $this->makeScheduledBatch(1, 'certified')->first();
        $this->actingAs($a->user)->get(route('asesi.surveilans.pdf'))->assertNotFound();

        app(SurveilansService::class)->save($a, $this->validPayload());

        $res = $this->actingAs($a->user)->get(route('asesi.surveilans.pdf'));
        $res->assertOk();
        $this->assertStringContainsString('application/pdf', $res->headers->get('content-type'));
    }

    public function test_pdf_view_renders_checked_boxes_and_petugas(): void
    {
        $a = $this->makeScheduledBatch(1, 'certified')->first();
        $s = app(SurveilansService::class)->save($a, $this->validPayload());
        $render = function () use ($a) {
            $a = $a->fresh(['surveilans', 'user']);
            return view('pdf.surveilans', [
                'asesmen' => $a, 'surveilans' => $a->surveilans, 'jawaban' => $a->surveilans->jawaban,
                'cfg' => config('surveilans'), 'kopSrc' => null, 'ttdSrc' => null,
            ])->render();
        };

        // Belum diverifikasi → kolom petugas masih kosong
        $html = $render();
        $this->assertStringContainsString('<span class="box">☑</span> Bekerja di perusahaan swasta', $html);
        $this->assertStringContainsString('<span class="box">☐</span> Wirausaha', $html);
        $this->assertSame(8 + 5, substr_count($html, '<td class="c box">☑</td>')); // satu centang per pernyataan Likert
        $this->assertStringContainsString('FORMULIR SURVEILANS PEMEGANG SERTIFIKAT KOMPETENSI', $html);
        $this->assertStringNotContainsString('alt="TTD Petugas"', $html);

        // Setelah diverifikasi admin → nama + TTD petugas tampil
        app(SurveilansService::class)->verifikasi($s, [
            'petugas_surveilans' => 'Siti Petugas', 'signature' => $this->sig(),
        ], $this->makeAdmin());
        $html = $render();
        $this->assertStringContainsString('(Siti Petugas)', $html);
        $this->assertStringContainsString('alt="TTD Petugas"', $html);
        $this->assertStringContainsString('Diverifikasi LSP:', $html);
    }

    private function sig(): string
    {
        // PNG 1x1 transparan
        return 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=';
    }

    // ── Admin ──────────────────────────────────────────────────────────────

    public function test_admin_batch_show_has_surveilans_column_and_progress(): void
    {
        $batch = $this->makeScheduledBatch(3, 'certified');
        $batch[2]->update(['status' => 'assessed', 'result' => 'belum_kompeten']);
        app(SurveilansService::class)->save($batch[0], $this->validPayload());

        $this->actingAs($this->makeAdmin())
            ->get(route('admin.asesi.batch.show', $batch[0]->collective_batch_id))
            ->assertOk()
            ->assertSee('Surveilans')
            ->assertSee('1/2')
            ->assertSee(route('admin.surveilans.detail', $batch[0]))
            ->assertSee('Rekap Surveilans Excel');
    }

    public function test_admin_mandiri_page_has_surveilans_column(): void
    {
        $a = $this->makeScheduledBatch(1, 'certified')->first();
        $a->update(['is_collective' => false, 'collective_batch_id' => null]);
        app(SurveilansService::class)->save($a->fresh(), $this->validPayload());

        $this->actingAs($this->makeAdmin())
            ->get(route('admin.asesi.mandiri-per-tuk', $a->tuk_id))
            ->assertOk()
            ->assertSee('Surveilans')
            ->assertSee('1/1')
            ->assertSee(route('admin.surveilans.detail', $a));
    }

    public function test_admin_detail_verifikasi_pdf_and_export(): void
    {
        $a     = $this->makeScheduledBatch(1, 'certified')->first();
        app(SurveilansService::class)->save($a, $this->validPayload());
        $admin = $this->makeAdmin();

        $this->actingAs($admin)->get(route('admin.surveilans.detail', $a))
            ->assertOk()->assertSee('Lebih percaya diri.')->assertSee('Menunggu verifikasi')
            ->assertSee(route('admin.surveilans.verifikasi', $a));

        // Tanpa tanda tangan ditolak
        $this->actingAs($admin)->postJson(route('admin.surveilans.verifikasi', $a), ['petugas_surveilans' => 'Budi Petugas'])
            ->assertStatus(422)->assertJson(['success' => false]);
        $this->assertNull($a->surveilans()->value('diverifikasi_at'));

        $this->actingAs($admin)->postJson(route('admin.surveilans.verifikasi', $a), [
            'petugas_surveilans' => 'Budi Petugas', 'signature' => $this->sig(),
        ])->assertOk()->assertJson(['success' => true]);
        $s = $a->surveilans()->first();
        $this->assertSame('Budi Petugas', $s->petugas_surveilans);
        $this->assertSame($admin->id, $s->petugas_id);
        $this->assertTrue($s->isVerified());
        $this->assertStringStartsWith('iVBOR', $s->ttd_petugas); // prefix data: dibuang

        $this->actingAs($admin)->get(route('admin.surveilans.detail', $a))
            ->assertOk()->assertSee('Diverifikasi')->assertSee('Budi Petugas');

        $this->actingAs($admin)->get(route('admin.surveilans.pdf', $a))->assertOk();

        $res = $this->actingAs($admin)->get(route('admin.surveilans.export.batch', $a->collective_batch_id));
        $res->assertOk();
        $this->assertStringContainsString('Rekap_Surveilans_', $res->headers->get('content-disposition'));
    }

    public function test_asesi_edit_after_verification_resets_verification(): void
    {
        $a = $this->makeScheduledBatch(1, 'certified')->first();
        $s = app(SurveilansService::class)->save($a, $this->validPayload());
        app(SurveilansService::class)->verifikasi($s, ['petugas_surveilans' => 'Budi', 'signature' => $this->sig()], $this->makeAdmin());
        $this->assertTrue($s->fresh()->isVerified());

        $this->actingAs($a->user)->get(route('asesi.surveilans', ['edit' => 1]))
            ->assertOk()->assertSee('verifikasi akan dibatalkan');

        $this->actingAs($a->user)->postJson(route('asesi.surveilans.submit'), $this->validPayload())->assertOk();
        $s = $s->fresh();
        $this->assertFalse($s->isVerified());
        $this->assertNull($s->ttd_petugas);

        $this->actingAs($a->user)->get(route('asesi.surveilans'))->assertOk()->assertSee('Menunggu verifikasi');
    }

    public function test_verifikasi_requires_submitted_and_admin(): void
    {
        $a = $this->makeScheduledBatch(1, 'certified')->first();
        $this->actingAs($this->makeAdmin())->postJson(route('admin.surveilans.verifikasi', $a), [
            'petugas_surveilans' => 'X', 'signature' => $this->sig(),
        ])->assertNotFound();

        app(SurveilansService::class)->save($a, $this->validPayload());
        $res = $this->actingAs($a->user)->postJson(route('admin.surveilans.verifikasi', $a), [
            'petugas_surveilans' => 'X', 'signature' => $this->sig(),
        ]);
        $this->assertContains($res->status(), [302, 403]);
        $this->assertNull($a->surveilans()->value('diverifikasi_at'));
    }

    public function test_other_roles_cannot_access_admin_routes(): void
    {
        $a = $this->makeScheduledBatch(1, 'certified')->first();
        app(SurveilansService::class)->save($a, $this->validPayload());

        foreach (['tuk', 'asesor', 'asesi'] as $role) {
            $res = $this->actingAs($this->makeUserWithRole($role))->get(route('admin.surveilans.detail', $a));
            $this->assertContains($res->status(), [302, 403], $role);
        }
    }

    public function test_surveilans_does_not_change_asesmen_status(): void
    {
        $a = $this->makeScheduledBatch(1, 'certificate_distributed')->first();

        $this->actingAs($a->user)->postJson(route('asesi.surveilans.submit'), $this->validPayload())->assertOk();

        $this->assertSame('certificate_distributed', $a->fresh()->status);
    }
}

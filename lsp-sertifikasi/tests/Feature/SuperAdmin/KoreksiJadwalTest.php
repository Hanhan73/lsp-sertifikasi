<?php

namespace Tests\Feature\SuperAdmin;

use App\Models\BeritaAcara;
use App\Models\HonorPayment;
use App\Models\HonorPaymentDetail;
use App\Models\Schedule;
use App\Services\KoreksiDataService;
use RuntimeException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesPraAsesmenFixtures;
use Tests\TestCase;

class KoreksiJadwalTest extends TestCase
{
    use RefreshDatabase, MakesPraAsesmenFixtures;

    private function jadwalPending(): Schedule
    {
        $schedule = $this->makeScheduleFor($this->makeBatch(2, false, 'verified'));
        $schedule->update(['approval_status' => 'pending_approval']);

        return $schedule->fresh();
    }

    public function test_nomor_st_tidak_dobel_setelah_batal(): void
    {
        $direktur = $this->makeUserWithRole('direktur');
        $a = $this->jadwalPending();
        $b = $this->jadwalPending();

        $this->actingAs($direktur)->post(route('direktur.schedules.approve', $a));
        $a->refresh();
        $this->assertNotNull($a->sk_number);

        $a->update(['approval_status' => 'cancelled', 'cancelled_at' => now()]);

        $this->actingAs($direktur)->post(route('direktur.schedules.approve', $b));
        $this->assertNotSame($a->sk_number, $b->fresh()->sk_number);
    }

    public function test_tuk_tidak_bisa_hapus_jadwal_approved(): void
    {
        $schedule = $this->makeScheduleFor($this->makeBatch(1, false, 'verified'));
        $tukUser = $schedule->tuk->user;

        $this->actingAs($tukUser)->deleteJson(route('tuk.schedules.delete-ajax', $schedule))->assertStatus(422);
        $this->assertNotNull($schedule->fresh());
    }

    // ── Koreksi jadwal approved ─────────────────────────────────────────

    /** Jadwal approved lengkap dengan nomor & PDF surat tugas, lewat alur Direktur. */
    private function jadwalApproved(int $jumlah = 2): Schedule
    {
        [, $asesor] = $this->makeAsesorUser();
        $schedule = $this->makeScheduleFor($this->makeBatch($jumlah, false, 'verified'), $asesor);
        $schedule->update(['approval_status' => 'pending_approval']);
        $this->actingAs($this->makeUserWithRole('direktur'))->post(route('direktur.schedules.approve', $schedule));

        $this->actingAs($this->makeAdmin());

        return $schedule->fresh();
    }

    private function dataUbah(Schedule $s, array $ubah): array
    {
        return array_merge([
            'assessment_date' => $s->assessment_date->toDateString(),
            'start_time' => '08:00', 'end_time' => '16:00',
            'location_type' => 'offline', 'location' => $s->location,
        ], $ubah);
    }

    public function test_ubah_jadwal_approved_memperbarui_dan_nomor_tetap(): void
    {
        $s = $this->jadwalApproved();
        $nomor = $s->sk_number;
        $besok = today()->addDays(3)->toDateString();

        $p = app(KoreksiDataService::class)->cekUbahJadwal($s, $this->dataUbah($s, ['assessment_date' => $besok]));
        $this->assertTrue($p->boleh());
        $this->assertStringContainsString('Tanggal', implode(' ', $p->dampak));

        app(KoreksiDataService::class)->jalankanUbahJadwal($s, $this->dataUbah($s, ['assessment_date' => $besok]), 'Salah input tanggal ujikom');

        $s->refresh();
        $this->assertSame($besok, $s->assessment_date->toDateString());
        $this->assertSame($nomor, $s->sk_number);
        $this->assertSame('approved', $s->approval_status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'koreksi.ubah_jadwal', 'subject_id' => $s->id]);
    }

    public function test_ubah_jadwal_tanpa_perubahan_ditolak(): void
    {
        $s = $this->jadwalApproved();
        $this->assertFalse(app(KoreksiDataService::class)->cekUbahJadwal($s, $this->dataUbah($s, []))->boleh());
    }

    public function test_batal_jadwal_mengembalikan_asesi_ke_antrean(): void
    {
        $s = $this->jadwalApproved(2);

        app(KoreksiDataService::class)->jalankanBatalJadwal($s, 'Sekolah membatalkan pelaksanaan');

        $s->refresh();
        $this->assertSame('cancelled', $s->approval_status);
        $this->assertSame('Sekolah membatalkan pelaksanaan', $s->cancel_reason);
        $this->assertNotNull($s->sk_number);
        $this->assertSame(0, $s->asesmens()->count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'koreksi.batal_jadwal', 'subject_id' => $s->id]);
    }

    public function test_jadwal_ditolak_bila_ada_berita_acara(): void
    {
        $s = $this->jadwalApproved();
        BeritaAcara::create(['schedule_id' => $s->id, 'tanggal_pelaksanaan' => today(), 'dibuat_oleh' => auth()->id()]);

        $this->expectException(RuntimeException::class);
        try {
            app(KoreksiDataService::class)->jalankanBatalJadwal($s, 'alasan cukup panjang');
        } finally {
            $this->assertSame('approved', $s->fresh()->approval_status);
        }
    }

    public function test_jadwal_ditolak_bila_honor_sudah_dibuat(): void
    {
        $s = $this->jadwalApproved();
        $honor = HonorPayment::create(['asesor_id' => $s->asesor_id, 'total' => 100000, 'dibuat_oleh' => auth()->id()]);
        HonorPaymentDetail::create(['honor_payment_id' => $honor->id, 'schedule_id' => $s->id,
            'jumlah_asesi' => 2, 'honor_per_asesi' => 50000, 'subtotal' => 100000]);

        $p = app(KoreksiDataService::class)->cekBatalJadwal($s);
        $this->assertFalse($p->boleh());
        $this->assertStringContainsString('Honor', implode(' ', $p->tolak));
    }

    public function test_jadwal_batal_tidak_masuk_siap_honor(): void
    {
        $s = $this->jadwalApproved();
        app(KoreksiDataService::class)->jalankanBatalJadwal($s, 'Sekolah membatalkan pelaksanaan');

        $this->assertFalse(Schedule::siapHonor()->whereKey($s->id)->exists());
    }

    public function test_jadwal_batal_tidak_tampil_di_daftar_asesor(): void
    {
        $s = $this->jadwalApproved();
        $asesorUser = $s->asesor->user;
        app(KoreksiDataService::class)->jalankanBatalJadwal($s, 'Sekolah membatalkan pelaksanaan');

        $res = $this->actingAs($asesorUser)->get(route('asesor.schedule', ['filter' => 'all']));
        $res->assertOk();
        $this->assertFalse($res->viewData('schedules')->contains('id', $s->id));
    }
}

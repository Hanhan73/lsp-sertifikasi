<?php

namespace Tests\Feature\Bendahara;

use App\Models\HonorPayment;
use App\Models\JournalEntry;
use App\Models\JournalEntryLine;
use Database\Seeders\ChartOfAccountSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesPraAsesmenFixtures;
use Tests\TestCase;

/**
 * Uang harian asesor per jadwal di kwitansi honor (opsional, dicentang bendahara).
 * Honor di fixture: 3 asesi × Rp 100.000 = Rp 300.000 per jadwal.
 */
class HonorUangHarianTest extends TestCase
{
    use RefreshDatabase, MakesPraAsesmenFixtures;

    private function siapkan(int $jumlahJadwal = 1): array
    {
        $this->seed(ChartOfAccountSeeder::class);
        [, $asesor] = $this->makeAsesorUser();

        $schedules = collect(range(1, $jumlahJadwal))->map(function () use ($asesor) {
            $schedule = $this->makeScheduleFor($this->makeBatch(3, true, 'pra_asesmen_started'), $asesor);
            $schedule->update(['approval_status' => 'approved', 'assessment_date' => today()->subDays(2)]);
            return $schedule->fresh();
        });

        return [$asesor, $schedules, $this->makeUserWithRole('bendahara')];
    }

    private function honorAmounts($schedules): array
    {
        return $schedules->mapWithKeys(fn ($s) => [$s->id => '100.000'])->all();
    }

    private function jurnalDibuat(HonorPayment $honor)
    {
        $entry = JournalEntry::where('ref_type', HonorPayment::class . '_dibuat')->where('ref_id', $honor->id)->get();
        $this->assertCount(1, $entry, 'Harus ada tepat satu jurnal pengakuan beban.');

        return JournalEntryLine::where('journal_entry_id', $entry->first()->id)->with('akun')->get();
    }

    public function test_kwitansi_dengan_uang_harian_di_satu_jadwal(): void
    {
        [$asesor, $schedules, $bendahara] = $this->siapkan(2);
        [$a, $b] = [$schedules[0], $schedules[1]];

        $this->actingAs($bendahara)->post(route('bendahara.honor.store', $asesor), [
            'schedule_ids'         => [$a->id, $b->id],
            'honor_amounts'        => $this->honorAmounts($schedules),
            'uang_harian'          => [$a->id => '1'],
            'uang_harian_per_hari' => [$a->id => '500.000', $b->id => '500.000'], // b tidak dicentang → diabaikan
            'uang_harian_hari'     => [$a->id => '2'],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $honor = HonorPayment::with('details')->where('asesor_id', $asesor->id)->firstOrFail();
        $da    = $honor->details->firstWhere('schedule_id', $a->id);
        $db    = $honor->details->firstWhere('schedule_id', $b->id);

        $this->assertSame(500000, $da->uang_harian_per_hari);
        $this->assertSame(2, $da->uang_harian_hari);
        $this->assertSame(1000000, $da->uang_harian);
        $this->assertSame(300000, (int) $da->subtotal, 'subtotal tetap honor saja');
        $this->assertSame(0, $db->uang_harian);
        $this->assertNull($db->uang_harian_per_hari);
        $this->assertSame(1600000, (int) $honor->total); // 300rb + 300rb + 1jt
        $this->assertSame(600000, $honor->total_honor);
        $this->assertSame(1000000, $honor->total_uang_harian);

        // Default akun uang harian = akun honor → satu baris beban 5-001 sebesar total
        $lines = $this->jurnalDibuat($honor);
        $this->assertSame(1600000.0, (float) $lines->firstWhere('akun.kode', '5-001')->debit);
        $this->assertSame(1600000.0, (float) $lines->firstWhere('akun.kode', '2-001')->kredit);
        $this->assertCount(2, $lines);

        $this->actingAs($bendahara)->get(route('bendahara.honor.payment.show', $honor))
            ->assertOk()->assertSee('Total Uang Harian')->assertSee('2 hari');
    }

    public function test_kwitansi_tanpa_uang_harian_sama_seperti_sebelumnya(): void
    {
        [$asesor, $schedules, $bendahara] = $this->siapkan();

        $this->actingAs($bendahara)->post(route('bendahara.honor.store', $asesor), [
            'schedule_ids'  => [$schedules[0]->id],
            'honor_amounts' => $this->honorAmounts($schedules),
        ])->assertRedirect()->assertSessionHasNoErrors();

        $honor = HonorPayment::with('details')->firstOrFail();
        $this->assertSame(300000, (int) $honor->total);
        $this->assertSame(0, $honor->details->first()->uang_harian);
        $this->assertFalse($honor->ada_uang_harian);

        $this->actingAs($bendahara)->get(route('bendahara.honor.payment.show', $honor))
            ->assertOk()->assertDontSee('Total Uang Harian');
    }

    public function test_uang_harian_dicentang_tanpa_nominal_atau_hari_salah_ditolak(): void
    {
        [$asesor, $schedules, $bendahara] = $this->siapkan();
        $id = $schedules[0]->id;

        $this->actingAs($bendahara)->post(route('bendahara.honor.store', $asesor), [
            'schedule_ids'         => [$id],
            'honor_amounts'        => $this->honorAmounts($schedules),
            'uang_harian'          => [$id => '1'],
            'uang_harian_per_hari' => [$id => ''],
        ])->assertSessionHasErrors("uang_harian_per_hari.{$id}");

        $this->actingAs($bendahara)->post(route('bendahara.honor.store', $asesor), [
            'schedule_ids'         => [$id],
            'honor_amounts'        => $this->honorAmounts($schedules),
            'uang_harian'          => [$id => '1'],
            'uang_harian_per_hari' => [$id => '500000'],
            'uang_harian_hari'     => [$id => '0'],
        ])->assertSessionHasErrors("uang_harian_hari.{$id}");

        $this->assertSame(0, HonorPayment::count());
    }

    public function test_uang_harian_kwitansi_menunggu_bisa_diubah_dan_jurnal_ikut(): void
    {
        [$asesor, $schedules, $bendahara] = $this->siapkan();
        $id = $schedules[0]->id;

        $this->actingAs($bendahara)->post(route('bendahara.honor.store', $asesor), [
            'schedule_ids'  => [$id],
            'honor_amounts' => $this->honorAmounts($schedules),
        ]);
        $honor = HonorPayment::firstOrFail();

        // Tambah uang harian
        $this->actingAs($bendahara)->patch(route('bendahara.honor.payment.uang-harian.update', $honor), [
            'uang_harian'          => [$id => '1'],
            'uang_harian_per_hari' => [$id => '500.000'],
            'uang_harian_hari'     => [$id => '1'],
        ])->assertRedirect(route('bendahara.honor.payment.show', $honor))->assertSessionHasNoErrors();

        $honor->refresh();
        $this->assertSame(800000, (int) $honor->total);
        $this->assertSame(800000.0, (float) $this->jurnalDibuat($honor)->firstWhere('akun.kode', '5-001')->debit);

        // Hapus lagi uang hariannya (tidak dicentang)
        $this->actingAs($bendahara)->patch(route('bendahara.honor.payment.uang-harian.update', $honor), [])
            ->assertSessionHasNoErrors();

        $honor->refresh();
        $this->assertSame(300000, (int) $honor->total);
        $this->assertSame(0, $honor->details()->first()->uang_harian);
        $this->assertSame(300000.0, (float) $this->jurnalDibuat($honor)->firstWhere('akun.kode', '5-001')->debit);
    }

    public function test_uang_harian_tidak_bisa_diubah_setelah_ada_bukti_transfer(): void
    {
        [$asesor, $schedules, $bendahara] = $this->siapkan();
        $id = $schedules[0]->id;

        $this->actingAs($bendahara)->post(route('bendahara.honor.store', $asesor), [
            'schedule_ids'  => [$id],
            'honor_amounts' => $this->honorAmounts($schedules),
        ]);
        $honor = HonorPayment::firstOrFail();
        $honor->update(['status' => 'sudah_dibayar', 'bukti_transfer_path' => 'honor/bukti.pdf']);

        $this->actingAs($bendahara)->patch(route('bendahara.honor.payment.uang-harian.update', $honor), [
            'uang_harian'          => [$id => '1'],
            'uang_harian_per_hari' => [$id => '500000'],
            'uang_harian_hari'     => [$id => '1'],
        ])->assertSessionHas('error');

        $this->assertSame(300000, (int) $honor->fresh()->total);
        $this->assertSame(0, $honor->details()->first()->uang_harian);
    }

    public function test_akun_uang_harian_dipisah_kalau_config_diubah(): void
    {
        [$asesor, $schedules, $bendahara] = $this->siapkan();
        $id = $schedules[0]->id;
        config(['honor.akun_uang_harian' => '5-002']);

        $this->actingAs($bendahara)->post(route('bendahara.honor.store', $asesor), [
            'schedule_ids'         => [$id],
            'honor_amounts'        => $this->honorAmounts($schedules),
            'uang_harian'          => [$id => '1'],
            'uang_harian_per_hari' => [$id => '500000'],
            'uang_harian_hari'     => [$id => '1'],
        ])->assertSessionHasNoErrors();

        $lines = $this->jurnalDibuat(HonorPayment::firstOrFail());
        $this->assertCount(3, $lines);
        $this->assertSame(300000.0, (float) $lines->firstWhere('akun.kode', '5-001')->debit);
        $this->assertSame(500000.0, (float) $lines->firstWhere('akun.kode', '5-002')->debit);
        $this->assertSame(800000.0, (float) $lines->firstWhere('akun.kode', '2-001')->kredit);
    }

    public function test_nomor_kwitansi_dan_jurnal_tidak_bentrok_setelah_kwitansi_dihapus(): void
    {
        [$asesor, $schedules, $bendahara] = $this->siapkan(3);
        $buat = fn ($s) => $this->actingAs($bendahara)->post(route('bendahara.honor.store', $asesor), [
            'schedule_ids'  => [$s->id],
            'honor_amounts' => [$s->id => '100.000'],
        ]);

        $buat($schedules[0]);
        $buat($schedules[1]);
        // Hapus kwitansi pertama → dulu nomor berikutnya = jumlah+1 = nomor kwitansi kedua (unique gagal)
        $this->actingAs($bendahara)->deleteJson(route('bendahara.honor.payment.destroy', HonorPayment::orderBy('id')->first()))
            ->assertOk();

        $buat($schedules[2])->assertSessionMissing('error');

        $this->assertSame(2, HonorPayment::count());
        $this->assertSame(2, HonorPayment::distinct()->count('nomor_kwitansi'));
        $this->assertSame(2, JournalEntry::where('ref_type', HonorPayment::class . '_dibuat')->count());
    }

    public function test_asesor_melihat_uang_harian_dan_pdf_kwitansi_terbentuk(): void
    {
        [$asesor, $schedules, $bendahara] = $this->siapkan();
        $id = $schedules[0]->id;

        $this->actingAs($bendahara)->post(route('bendahara.honor.store', $asesor), [
            'schedule_ids'         => [$id],
            'honor_amounts'        => $this->honorAmounts($schedules),
            'uang_harian'          => [$id => '1'],
            'uang_harian_per_hari' => [$id => '500000'],
            'uang_harian_hari'     => [$id => '3'],
        ]);
        $honor = HonorPayment::firstOrFail();
        $honor->update(['status' => 'sudah_dibayar']);

        $this->actingAs($bendahara)->get(route('bendahara.honor.payment.kwitansi', ['honor' => $honor, 'preview' => 1]))
            ->assertOk()->assertHeader('content-type', 'application/pdf');

        $this->actingAs($asesor->user)->get(route('asesor.honor.show', $honor))
            ->assertOk()->assertSee('Total Uang Harian')->assertSee('1.500.000');
    }
}

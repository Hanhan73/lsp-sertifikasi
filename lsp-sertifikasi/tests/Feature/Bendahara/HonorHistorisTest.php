<?php

namespace Tests\Feature\Bendahara;

use App\Models\HonorPayment;
use App\Models\JournalEntry;
use App\Models\JournalEntryLine;
use Database\Seeders\ChartOfAccountSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\MakesPraAsesmenFixtures;
use Tests\TestCase;

/**
 * Honor asesor yang sudah dibayar sebelum sistem: dicatat bendahara, langsung dikonfirmasi,
 * rincian (tanggal/skema/TUK/jumlah asesi/tarif) bebas diisi & diubah, jurnal seperti honor biasa.
 */
class HonorHistorisTest extends TestCase
{
    use RefreshDatabase, MakesPraAsesmenFixtures;

    private function siapkan(): array
    {
        $this->seed(ChartOfAccountSeeder::class);
        [$userAsesor, $asesor] = $this->makeAsesorUser();

        return [$asesor, $this->makeUserWithRole('bendahara'), $userAsesor];
    }

    private function isian(array $ubah = [], array $rows = null): array
    {
        return array_merge([
            'nomor_kwitansi'   => '012/LSP-KAP/KEU.KK/VIII/2026',
            'tanggal_kwitansi' => '2026-08-10',
            'tanggal_bayar'    => '2026-08-12',
            'catat_jurnal'     => '1',
            'catatan'          => 'Dibayar tunai, kwitansi kertas',
            'rows'             => $rows ?? [
                [
                    'tanggal_asesmen'      => '2026-08-01',
                    'skema_nama'           => 'Skema Lama Barista',
                    'tuk_nama'             => 'SMK Lama',
                    'jumlah_asesi'         => '10',
                    'honor_per_asesi'      => '100.000',
                    'uang_harian_per_hari' => '250.000',
                    'uang_harian_hari'     => '2',
                ],
                [
                    'tanggal_asesmen' => '2026-08-05',
                    'skema_nama'      => 'Skema Lama Kasir',
                    'jumlah_asesi'    => '4',
                    'honor_per_asesi' => '150000',
                ],
                // baris kosong diabaikan
                ['tanggal_asesmen' => '', 'skema_nama' => '', 'jumlah_asesi' => '', 'honor_per_asesi' => ''],
            ],
        ], $ubah);
    }

    private function jurnal(HonorPayment $honor, string $refType)
    {
        return JournalEntry::where('ref_type', $refType)->where('ref_id', $honor->id)->get();
    }

    public function test_bendahara_mencatat_honor_lama_langsung_dikonfirmasi_dengan_jurnal(): void
    {
        [$asesor, $bendahara, $userAsesor] = $this->siapkan();

        $this->actingAs($bendahara)->get(route('bendahara.honor.historis.create'))->assertOk();
        $this->actingAs($bendahara)->get(route('bendahara.honor.historis.create', ['asesor' => $asesor->id]))
            ->assertOk()->assertSee('Rincian Asesmen');

        $this->actingAs($bendahara)
            ->post(route('bendahara.honor.historis.store'), $this->isian(['asesor_id' => $asesor->id]))
            ->assertRedirect()->assertSessionHasNoErrors();

        $honor = HonorPayment::with('details')->firstOrFail();
        $this->assertTrue($honor->is_historis);
        $this->assertSame('dikonfirmasi', $honor->status);
        $this->assertSame('2026-08-12', $honor->dibayar_at->toDateString());
        $this->assertSame('2026-08-12', $honor->dikonfirmasi_at->toDateString());
        $this->assertCount(2, $honor->details);
        // 10×100rb + 2×250rb + 4×150rb
        $this->assertSame(2100000, (int) $honor->total);

        $d = $honor->details->firstWhere('skema_nama', 'Skema Lama Barista');
        $this->assertNull($d->schedule_id);
        $this->assertSame('SMK Lama', $d->tuk_label);
        $this->assertSame(500000, $d->uang_harian);

        $dibuat  = $this->jurnal($honor, HonorPayment::class . '_dibuat');
        $dibayar = $this->jurnal($honor, HonorPayment::class);
        $this->assertCount(1, $dibuat);
        $this->assertCount(1, $dibayar);
        $this->assertSame('2026-08-10', $dibuat->first()->tanggal->toDateString());
        $this->assertSame('2026-08-12', $dibayar->first()->tanggal->toDateString());
        $this->assertSame(2100000.0, (float) JournalEntryLine::where('journal_entry_id', $dibayar->first()->id)->sum('kredit'));

        // Halaman detail, PDF kwitansi, dan tampilan asesor tetap jalan tanpa jadwal
        $this->actingAs($bendahara)->get(route('bendahara.honor.payment.show', $honor))
            ->assertOk()->assertSee('Skema Lama Barista')->assertSee('Sebelum sistem')->assertSee('Ubah Rincian');
        $this->actingAs($bendahara)->get(route('bendahara.honor.payment.kwitansi', ['honor' => $honor, 'preview' => 1]))
            ->assertOk();
        $this->actingAs($userAsesor)->get(route('asesor.honor.show', $honor))
            ->assertOk()->assertSee('Skema Lama Kasir');
    }

    public function test_tanpa_catat_jurnal_tidak_membuat_jurnal(): void
    {
        [$asesor, $bendahara] = $this->siapkan();

        $this->actingAs($bendahara)
            ->post(route('bendahara.honor.historis.store'), $this->isian(['asesor_id' => $asesor->id, 'catat_jurnal' => '0']))
            ->assertSessionHasNoErrors();

        $this->assertSame(0, JournalEntry::count());
        $this->assertSame('dikonfirmasi', HonorPayment::firstOrFail()->status);
    }

    public function test_bendahara_bisa_mengubah_rincian_dan_jurnal_ikut_dihitung_ulang(): void
    {
        [$asesor, $bendahara] = $this->siapkan();
        $this->actingAs($bendahara)
            ->post(route('bendahara.honor.historis.store'), $this->isian(['asesor_id' => $asesor->id]));
        $honor = HonorPayment::firstOrFail();

        $this->actingAs($bendahara)->get(route('bendahara.honor.historis.edit', $honor))
            ->assertOk()->assertSee('Skema Lama Barista');

        $this->actingAs($bendahara)->put(route('bendahara.honor.historis.update', $honor), $this->isian([], [[
            'tanggal_asesmen' => '2026-08-03',
            'skema_nama'      => 'Skema Baru',
            'tuk_nama'        => 'TUK Pengganti',
            'jumlah_asesi'    => '7',
            'honor_per_asesi' => '200.000',
        ]]))->assertRedirect(route('bendahara.honor.payment.show', $honor))->assertSessionHasNoErrors();

        $honor->refresh()->load('details');
        $this->assertSame(1400000, (int) $honor->total);
        $this->assertCount(1, $honor->details);
        $this->assertSame('TUK Pengganti', $honor->details->first()->tuk_nama);
        $this->assertSame(7, (int) $honor->details->first()->jumlah_asesi);

        $dibuat = $this->jurnal($honor, HonorPayment::class . '_dibuat');
        $this->assertCount(1, $dibuat, 'jurnal lama diganti, bukan ditambah');
        $this->assertSame(1400000.0, (float) JournalEntryLine::where('journal_entry_id', $dibuat->first()->id)->sum('debit'));
        $this->assertCount(1, $this->jurnal($honor, HonorPayment::class));

        // Matikan jurnal saat edit → jurnal dihapus
        $this->actingAs($bendahara)->put(route('bendahara.honor.historis.update', $honor),
            $this->isian(['catat_jurnal' => '0']))->assertSessionHasNoErrors();
        $this->assertSame(0, JournalEntry::count());
    }

    public function test_jadwal_sistem_bisa_dipakai_dan_tidak_bisa_dikwitansi_dua_kali(): void
    {
        [$asesor, $bendahara] = $this->siapkan();
        $schedule = $this->makeScheduleFor($this->makeBatch(3, true, 'pra_asesmen_started'), $asesor);

        $baris = [[
            'schedule_id'     => $schedule->id,
            'tanggal_asesmen' => '2026-08-01',
            'skema_nama'      => 'Skema Diubah',
            'jumlah_asesi'    => '5', // boleh beda dari jumlah asesi jadwal
            'honor_per_asesi' => '100000',
        ]];

        $this->actingAs($bendahara)
            ->post(route('bendahara.honor.historis.store'), $this->isian(['asesor_id' => $asesor->id], $baris))
            ->assertSessionHasNoErrors();
        $this->assertSame($schedule->id, HonorPayment::firstOrFail()->details()->first()->schedule_id);
        $this->assertSame(500000, (int) HonorPayment::firstOrFail()->total);

        $this->actingAs($bendahara)
            ->post(route('bendahara.honor.historis.store'), $this->isian([
                'asesor_id' => $asesor->id, 'nomor_kwitansi' => '013/LSP-KAP/KEU.KK/VIII/2026',
            ], $baris))
            ->assertSessionHasErrors('rows.0.schedule_id');
        $this->assertSame(1, HonorPayment::count());
    }

    public function test_validasi_isian(): void
    {
        [$asesor, $bendahara] = $this->siapkan();
        HonorPayment::create([
            'asesor_id' => $asesor->id, 'nomor_kwitansi' => 'SUDAH-ADA', 'tanggal_kwitansi' => '2026-08-01',
            'total' => 1, 'status' => 'menunggu_pembayaran', 'dibuat_oleh' => $bendahara->id,
        ]);

        $this->actingAs($bendahara)->post(route('bendahara.honor.historis.store'), $this->isian([
            'asesor_id'      => $asesor->id,
            'nomor_kwitansi' => 'SUDAH-ADA',
            'tanggal_bayar'  => '2026-08-01', // sebelum tanggal kwitansi
        ], [['tanggal_asesmen' => '2026-08-01', 'skema_nama' => '', 'jumlah_asesi' => '0', 'honor_per_asesi' => '1']]))
            ->assertSessionHasErrors(['nomor_kwitansi', 'tanggal_bayar', 'rows.0.skema_nama', 'rows.0.jumlah_asesi']);

        $this->actingAs($bendahara)->post(route('bendahara.honor.historis.store'), $this->isian(['asesor_id' => $asesor->id], []))
            ->assertSessionHasErrors('rows');

        $this->assertSame(1, HonorPayment::count());
    }

    public function test_bukti_opsional_bisa_diunggah_dan_diganti(): void
    {
        Storage::fake('private');
        [$asesor, $bendahara] = $this->siapkan();

        $this->actingAs($bendahara)->post(route('bendahara.honor.historis.store'), $this->isian([
            'asesor_id'      => $asesor->id,
            'bukti_transfer' => UploadedFile::fake()->create('bukti.pdf', 50, 'application/pdf'),
        ]))->assertSessionHasNoErrors();

        $honor = HonorPayment::firstOrFail();
        $lama  = $honor->bukti_transfer_path;
        Storage::disk('private')->assertExists($lama);

        $this->actingAs($bendahara)->put(route('bendahara.honor.historis.update', $honor), $this->isian([
            'bukti_transfer' => UploadedFile::fake()->image('baru.png'),
        ]))->assertSessionHasNoErrors();

        $honor->refresh();
        $this->assertNotSame($lama, $honor->bukti_transfer_path);
        Storage::disk('private')->assertMissing($lama);
        Storage::disk('private')->assertExists($honor->bukti_transfer_path);
    }

    public function test_honor_historis_bisa_dihapus_beserta_jurnal_tapi_honor_biasa_dikonfirmasi_tidak(): void
    {
        [$asesor, $bendahara] = $this->siapkan();
        $this->actingAs($bendahara)
            ->post(route('bendahara.honor.historis.store'), $this->isian(['asesor_id' => $asesor->id]));
        $honor = HonorPayment::firstOrFail();

        $this->actingAs($bendahara)->deleteJson(route('bendahara.honor.payment.destroy', $honor))
            ->assertOk()->assertJson(['success' => true]);
        $this->assertSame(0, HonorPayment::count());
        $this->assertSame(0, JournalEntry::count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'honor.historis.hapus']);

        $biasa = HonorPayment::create([
            'asesor_id' => $asesor->id, 'nomor_kwitansi' => 'BIASA-1', 'tanggal_kwitansi' => '2026-08-01',
            'total' => 1000, 'status' => 'dikonfirmasi', 'dibuat_oleh' => $bendahara->id,
        ]);
        $this->actingAs($bendahara)->deleteJson(route('bendahara.honor.payment.destroy', $biasa))->assertStatus(422);
        $this->actingAs($bendahara)->get(route('bendahara.honor.historis.edit', $biasa))->assertNotFound();
    }

    public function test_selain_bendahara_tidak_bisa_akses(): void
    {
        [$asesor, , $userAsesor] = $this->siapkan();

        $this->actingAs($userAsesor)->get(route('bendahara.honor.historis.create'))->assertForbidden();
        $this->actingAs($userAsesor)
            ->post(route('bendahara.honor.historis.store'), $this->isian(['asesor_id' => $asesor->id]))
            ->assertForbidden();
        $this->assertSame(0, HonorPayment::count());
    }
}

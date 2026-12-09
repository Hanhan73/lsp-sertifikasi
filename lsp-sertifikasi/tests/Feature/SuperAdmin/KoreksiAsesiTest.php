<?php

namespace Tests\Feature\SuperAdmin;

use App\Models\AplDua;
use App\Models\Asesmen;
use App\Models\AuditLog;
use App\Models\FrAk01;
use App\Models\Invoice;
use App\Models\Payment;
use App\Services\KoreksiDataService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\Concerns\MakesPraAsesmenFixtures;
use Tests\TestCase;

class KoreksiAsesiTest extends TestCase
{
    use RefreshDatabase, MakesPraAsesmenFixtures;

    private KoreksiDataService $svc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->svc = app(KoreksiDataService::class);
        $this->actingAs($this->makeAdmin());
    }

    private function asesiPraAsesmen(): Asesmen
    {
        $a = $this->makeBatch(2, false, 'pra_asesmen_started')->first();
        $this->submitDocs($a);

        return $a->fresh();
    }

    private function invoiceUntuk(string $batchId, int $tukId): void
    {
        Invoice::create([
            'invoice_number' => 'INV-' . uniqid(), 'sequence_number' => 1, 'invoice_year' => now()->year,
            'batch_ids' => [$batchId], 'tuk_id' => $tukId, 'issued_by' => auth()->id(), 'issued_at' => now(),
            'recipient_name' => 'Sekolah', 'items' => [], 'total_amount' => 100000, 'status' => 'sent',
        ]);
    }

    private function assertDitolak(callable $fn, string $pesan): void
    {
        try {
            $fn();
            $this->fail('Seharusnya ditolak');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString($pesan, $e->getMessage());
        }
    }

    // ── Skema ───────────────────────────────────────────────────────────

    public function test_ganti_skema_menghapus_dokumen_terikat_skema(): void
    {
        $a = $this->asesiPraAsesmen();
        $baru = $this->makeSkemaWithElemens();

        $this->assertTrue($this->svc->cekSkema($a, $baru->id)->boleh());
        $this->svc->jalankanSkema($a, $baru->id, 'Salah pilih skema saat daftar');

        $a->refresh();
        $this->assertSame($baru->id, $a->skema_id);
        $this->assertSame(0, AplDua::where('asesmen_id', $a->id)->count());
        $this->assertSame(0, FrAk01::where('asesmen_id', $a->id)->count());

        $log = AuditLog::where('action', 'koreksi.skema')->first();
        $this->assertSame('Salah pilih skema saat daftar', $log->properties['alasan']);
        $this->assertSame($baru->id, $log->properties['sesudah']['skema_id']);
    }

    public function test_ganti_ke_skema_yang_sama_ditolak(): void
    {
        $a = $this->asesiPraAsesmen();
        $this->assertDitolak(fn () => $this->svc->jalankanSkema($a, $a->skema_id, 'alasan panjang'), 'Tidak ada perubahan');
    }

    public function test_ganti_skema_ditolak_bila_sudah_terjadwal(): void
    {
        $batch = $this->makeBatch(1, false, 'verified');
        $this->makeScheduleFor($batch);
        $a = $batch->first()->fresh();
        $lama = $a->skema_id;

        $this->assertDitolak(fn () => $this->svc->jalankanSkema($a, $this->makeSkemaWithElemens()->id, 'alasan panjang'), 'sudah masuk jadwal');
        $this->assertSame($lama, $a->fresh()->skema_id);
    }

    // ── Batch ───────────────────────────────────────────────────────────

    public function test_pindah_batch_mengikuti_tuk_dan_skema_batch_tujuan(): void
    {
        $a = $this->asesiPraAsesmen();
        $tujuan = $this->makeBatch(2, false, 'pra_asesmen_started');

        $this->svc->jalankanBatch($a, $tujuan->first()->collective_batch_id, 'Seharusnya ikut batch sekolah lain');

        $a->refresh();
        $this->assertSame($tujuan->first()->collective_batch_id, $a->collective_batch_id);
        $this->assertSame($tujuan->first()->tuk_id, $a->tuk_id);
        $this->assertSame($tujuan->first()->skema_id, $a->skema_id);
        $this->assertSame(0, AplDua::where('asesmen_id', $a->id)->count(), 'skema berbeda → dokumen direset');
    }

    public function test_pindah_batch_ditolak_bila_batch_tujuan_sudah_ditagih(): void
    {
        $a = $this->asesiPraAsesmen();
        $tujuan = $this->makeBatch(1, false, 'pra_asesmen_started')->first();
        $this->invoiceUntuk($tujuan->collective_batch_id, $tujuan->tuk_id);

        $this->assertDitolak(fn () => $this->svc->jalankanBatch($a, $tujuan->collective_batch_id, 'alasan panjang'), 'invoice');
        $this->assertNotSame($tujuan->collective_batch_id, $a->fresh()->collective_batch_id);
    }

    // ── Jenis ───────────────────────────────────────────────────────────

    public function test_kolektif_menjadi_mandiri(): void
    {
        $a = $this->asesiPraAsesmen();

        $this->svc->jalankanJenisMandiri($a, 'Peserta mendaftar sendiri, bukan lewat sekolah');

        $a->refresh();
        $this->assertFalse($a->is_collective);
        $this->assertNull($a->collective_batch_id);
        $this->assertFalse((bool) $a->skip_payment);
    }

    public function test_kolektif_menjadi_mandiri_ditolak_bila_batch_sudah_ditagih(): void
    {
        $a = $this->asesiPraAsesmen();
        $this->invoiceUntuk($a->collective_batch_id, $a->tuk_id);

        $this->assertDitolak(fn () => $this->svc->jalankanJenisMandiri($a, 'alasan panjang'), 'invoice');
        $this->assertTrue($a->fresh()->is_collective);
    }

    public function test_mandiri_ke_batch_ditolak_bila_sudah_bayar(): void
    {
        $a = $this->asesiPraAsesmen();
        $a->update(['is_collective' => false, 'collective_batch_id' => null]);
        Payment::create(['asesmen_id' => $a->id, 'amount' => 500000, 'method' => 'transfer', 'status' => 'verified']);
        $tujuan = $this->makeBatch(1, false, 'pra_asesmen_started')->first();

        $this->assertDitolak(fn () => $this->svc->jalankanBatch($a->fresh(), $tujuan->collective_batch_id, 'alasan panjang'), 'pembayaran terverifikasi');
    }

    // ── TUK mandiri ─────────────────────────────────────────────────────

    public function test_ganti_tuk_hanya_untuk_mandiri(): void
    {
        $a = $this->asesiPraAsesmen();
        $tuk = $this->makeTuk();

        $this->assertDitolak(fn () => $this->svc->jalankanTukMandiri($a, $tuk->id, 'alasan panjang'), 'Pindah batch');

        $a->update(['is_collective' => false, 'collective_batch_id' => null]);
        $this->svc->jalankanTukMandiri($a->fresh(), $tuk->id, 'Pindah lokasi ujian');
        $this->assertSame($tuk->id, $a->fresh()->tuk_id);
    }

    // ── Mundurkan tahap ─────────────────────────────────────────────────

    public function test_buka_dokumen_mengembalikan_ke_draft(): void
    {
        $a = $this->asesiPraAsesmen();
        $a->apldua->update(['status' => 'verified', 'ttd_asesor' => 'x', 'verified_at' => now()]);

        $this->svc->jalankanBukaDokumen($a->fresh(), true, true, 'Asesi salah centang K/BK');

        $this->assertSame('draft', $a->apldua->fresh()->status);
        $this->assertNull($a->apldua->fresh()->ttd_asesor);
        $this->assertSame('draft', $a->frak01->fresh()->status);
    }

    public function test_buka_dokumen_ditolak_bila_sudah_ada_hasil(): void
    {
        $a = $this->asesiPraAsesmen();
        $a->update(['result' => 'kompeten', 'status' => 'assessed']);

        $this->assertDitolak(fn () => $this->svc->jalankanBukaDokumen($a->fresh(), true, false, 'alasan panjang'), 'hasil asesmen');
        $this->assertSame('submitted', $a->apldua->fresh()->status);
    }

    public function test_keluarkan_dari_jadwal(): void
    {
        $batch = $this->makeBatch(1, false, 'verified');
        $this->makeScheduleFor($batch);
        $a = $batch->first()->fresh();

        $this->svc->jalankanKeluarkan($a, false, false, 'Peserta pindah ke jadwal lain');

        $this->assertNull($a->fresh()->schedule_id);
        $this->assertDatabaseHas('audit_logs', ['action' => 'koreksi.keluarkan_jadwal', 'subject_id' => $a->id]);
    }

    // ── Dummy ───────────────────────────────────────────────────────────

    public function test_asesi_dummy_ditolak(): void
    {
        $a = $this->asesiPraAsesmen();
        $a->user->forceFill(['is_dummy' => true])->save();

        $p = $this->svc->cekSkema($a->fresh(), $this->makeSkemaWithElemens()->id);
        $this->assertFalse($p->boleh());
        $this->assertStringContainsString('simulasi', implode(' ', $p->tolak));
    }
}

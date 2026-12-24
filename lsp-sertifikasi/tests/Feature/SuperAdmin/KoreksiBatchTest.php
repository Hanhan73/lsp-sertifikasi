<?php

namespace Tests\Feature\SuperAdmin;

use App\Models\Asesmen;
use App\Models\AuditLog;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesPraAsesmenFixtures;
use Tests\TestCase;

/** Koreksi batch kolektif: hapus peserta Terdaftar massal & ganti TUK satu batch. */
class KoreksiBatchTest extends TestCase
{
    use RefreshDatabase, MakesPraAsesmenFixtures;

    private function super(): User
    {
        $u = $this->makeAdmin();
        $u->forceFill(['is_super_admin' => true])->save();

        return $u;
    }

    /** Batch 5 peserta: 3 Terdaftar, 2 sudah lengkap data. */
    private function batch(): array
    {
        $skema = $this->makeSkemaWithElemens();
        $tuk   = $this->makeTuk();
        $terdaftar = $this->makeBatch(3, false, 'registered', $skema, $tuk);
        $batchId   = $terdaftar->first()->collective_batch_id;
        $lengkap   = $this->makeBatch(2, false, 'data_completed', $skema, $tuk)
            ->each(fn ($a) => $a->update(['collective_batch_id' => $batchId]));

        return [$batchId, $terdaftar, $lengkap, $tuk];
    }

    private function jalankan(array $data)
    {
        return $this->actingAs($this->super())->postJson(route('super-admin.koreksi.jalankan'),
            $data + ['alasan' => 'peserta tidak jadi ikut asesmen']);
    }

    public function test_cari_batch_dan_buka_halaman(): void
    {
        [$batchId] = $this->batch();
        $super = $this->super();

        $this->actingAs($super)->get(route('super-admin.koreksi.index', ['q' => $batchId]))
            ->assertOk()->assertSee($batchId)->assertSee('Batch kolektif');
        $this->actingAs($super)->get(route('super-admin.koreksi.batch', $batchId))
            ->assertOk()->assertSee('Keluarkan peserta dari batch')->assertSee('Pilih yang masih Terdaftar')->assertSee('Ganti TUK batch');
    }

    public function test_keluarkan_peserta_terdaftar_menjadi_tanpa_batch_tanpa_menghapus(): void
    {
        [$batchId, $terdaftar, , $tuk] = $this->batch();
        $userIds = $terdaftar->pluck('user_id')->all();

        $this->jalankan([
            'aksi' => 'keluarkan_batch', 'batch_id' => $batchId,
            'asesmen_ids' => $terdaftar->pluck('id')->implode(','),
        ])->assertOk()->assertJson(['success' => true]);

        $this->assertSame(2, Asesmen::where('collective_batch_id', $batchId)->count());
        foreach ($terdaftar as $a) {
            $a->refresh();
            $this->assertNull($a->collective_batch_id);
            $this->assertTrue($a->is_collective, 'tetap kolektif, bukan mandiri');
            $this->assertSame($tuk->id, $a->tuk_id);
            $this->assertSame('registered', $a->status);
        }
        $this->assertSame(3, User::whereIn('id', $userIds)->count(), 'akun tidak dihapus');
        $log = AuditLog::where('action', 'koreksi.keluarkan_batch')->firstOrFail();
        $this->assertCount(3, $log->properties['sebelum']['peserta']);

        // Muncul di daftar "tanpa batch" dan bisa dimasukkan lagi ke batch
        $this->actingAs($this->super())->get(route('super-admin.koreksi.index'))
            ->assertOk()->assertSee('Peserta kolektif tanpa batch')->assertSee($terdaftar->first()->full_name);
        $this->jalankan(['aksi' => 'batch', 'asesmen_id' => $terdaftar->first()->id, 'batch_id' => $batchId])->assertOk();
        $this->assertSame($batchId, $terdaftar->first()->fresh()->collective_batch_id);
    }

    public function test_halaman_tuk_dan_admin_tetap_jalan_dengan_peserta_tanpa_batch(): void
    {
        [$batchId, $terdaftar, $lengkap, $tuk] = $this->batch();
        $this->jalankan([
            'aksi' => 'keluarkan_batch', 'batch_id' => $batchId, 'asesmen_ids' => (string) $lengkap->first()->id,
        ])->assertOk();

        $this->actingAs($tuk->user)->get(route('tuk.asesi'))->assertOk();
        $this->actingAs($this->makeAdmin())->get(route('admin.praasesmen.index'))->assertOk();
    }

    public function test_peserta_yang_sudah_lengkap_data_juga_bisa_dikeluarkan(): void
    {
        [$batchId, , $lengkap] = $this->batch();

        $this->jalankan([
            'aksi' => 'keluarkan_batch', 'batch_id' => $batchId, 'asesmen_ids' => (string) $lengkap->first()->id,
        ])->assertOk();
        $this->assertNull($lengkap->first()->fresh()->collective_batch_id);
        $this->assertSame('data_completed', $lengkap->first()->fresh()->status);
    }

    public function test_keluarkan_peserta_terjadwal_atau_berpembayaran_ditolak(): void
    {
        [$batchId, $terdaftar, $lengkap] = $this->batch();

        $this->makeScheduleFor(collect([$lengkap->first()]));
        $this->jalankan([
            'aksi' => 'keluarkan_batch', 'batch_id' => $batchId, 'asesmen_ids' => (string) $lengkap->first()->id,
        ])->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'jadwal'));

        Payment::create(['asesmen_id' => $terdaftar->first()->id, 'amount' => 1, 'method' => 'transfer', 'status' => 'pending']);
        $this->jalankan([
            'aksi' => 'keluarkan_batch', 'batch_id' => $batchId, 'asesmen_ids' => (string) $terdaftar->first()->id,
        ])->assertStatus(422);

        // Peserta dari batch lain tidak boleh ikut terkena
        $lain = $this->makeBatch(1, false, 'registered')->first();
        $this->jalankan([
            'aksi' => 'keluarkan_batch', 'batch_id' => $batchId, 'asesmen_ids' => (string) $lain->id,
        ])->assertStatus(422);

        $this->assertSame(5, Asesmen::where('collective_batch_id', $batchId)->count());
        $this->assertNotNull($lain->fresh()->collective_batch_id);
    }

    public function test_ganti_tuk_batch(): void
    {
        [$batchId, , , $tukLama] = $this->batch();
        $tukBaru = $this->makeTuk();

        $this->actingAs($this->super())->postJson(route('super-admin.koreksi.pratinjau'), [
            'aksi' => 'tuk_batch', 'batch_id' => $batchId, 'tuk_id' => $tukBaru->id,
        ])->assertOk()->assertJson(['boleh' => true]);

        $this->jalankan(['aksi' => 'tuk_batch', 'batch_id' => $batchId, 'tuk_id' => $tukBaru->id])
            ->assertOk()->assertJson(['success' => true]);

        $this->assertSame(0, Asesmen::where('collective_batch_id', $batchId)->where('tuk_id', $tukLama->id)->count());
        $this->assertSame(5, Asesmen::where('collective_batch_id', $batchId)->where('tuk_id', $tukBaru->id)->count());
        $this->assertTrue(AuditLog::where('action', 'koreksi.tuk_batch')->exists());
    }

    private function invoice(array $batchIds, int $tukId): Invoice
    {
        return Invoice::create([
            'invoice_number' => 'INV/' . uniqid(), 'sequence_number' => 1, 'invoice_year' => 2026, 'batch_ids' => $batchIds,
            'tuk_id' => $tukId, 'issued_by' => $this->makeUserWithRole('bendahara')->id, 'issued_at' => now(),
            'recipient_name' => 'TUK', 'items' => [], 'total_amount' => 1, 'status' => 'sent',
        ]);
    }

    public function test_ganti_tuk_paksa_ikut_pindahkan_jadwal_dan_invoice(): void
    {
        [$batchId, $terdaftar, $lengkap, $tukLama] = $this->batch();
        $tukBaru = $this->makeTuk();

        $jadwal  = $this->makeScheduleFor($terdaftar->concat($lengkap));
        $invoice = $this->invoice([$batchId], $tukLama->id);
        $angsuran = \App\Models\CollectivePayment::create([
            'invoice_id' => $invoice->id, 'batch_id' => $batchId, 'tuk_id' => $tukLama->id,
            'installment_number' => 1, 'amount' => 1, 'due_date' => today(), 'status' => 'pending',
        ]);

        $this->actingAs($this->super())->postJson(route('super-admin.koreksi.pratinjau'), [
            'aksi' => 'tuk_batch', 'batch_id' => $batchId, 'tuk_id' => $tukBaru->id,
        ])->assertOk()->assertJson(['boleh' => true]);

        $this->jalankan(['aksi' => 'tuk_batch', 'batch_id' => $batchId, 'tuk_id' => $tukBaru->id])
            ->assertOk()->assertJson(['success' => true]);

        $this->assertSame(5, Asesmen::where('collective_batch_id', $batchId)->where('tuk_id', $tukBaru->id)->count());
        $this->assertSame(5, Asesmen::where('schedule_id', $jadwal->id)->where('status', 'scheduled')->count());
        $this->assertSame($tukBaru->id, $jadwal->fresh()->tuk_id);
        $this->assertSame($tukBaru->id, $invoice->fresh()->tuk_id);
        $this->assertSame($tukBaru->id, $angsuran->fresh()->tuk_id);
    }

    public function test_ganti_tuk_ditolak_bila_jadwal_atau_invoice_gabungan(): void
    {
        [$batchId, $terdaftar, , $tukLama] = $this->batch();
        $tukBaru = $this->makeTuk();

        $this->invoice([$batchId, 'BATCH-LAIN'], $tukLama->id);
        $this->jalankan(['aksi' => 'tuk_batch', 'batch_id' => $batchId, 'tuk_id' => $tukBaru->id])
            ->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'batch lain'));
        Invoice::query()->delete();

        $orangLain = $this->makeBatch(1, false, 'registered', null, $tukLama)->first();
        $this->makeScheduleFor(collect([$terdaftar->first(), $orangLain]));
        $this->jalankan(['aksi' => 'tuk_batch', 'batch_id' => $batchId, 'tuk_id' => $tukBaru->id])
            ->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'di luar batch'));

        $this->assertSame(5, Asesmen::where('collective_batch_id', $batchId)->where('tuk_id', $tukLama->id)->count());
    }

    public function test_admin_biasa_tidak_bisa(): void
    {
        [$batchId, $terdaftar] = $this->batch();

        $this->actingAs($this->makeAdmin())->get(route('super-admin.koreksi.batch', $batchId))->assertForbidden();
        $this->actingAs($this->makeAdmin())->postJson(route('super-admin.koreksi.jalankan'), [
            'aksi' => 'keluarkan_batch', 'batch_id' => $batchId,
            'asesmen_ids' => $terdaftar->pluck('id')->implode(','), 'alasan' => 'alasan yang panjang',
        ])->assertForbidden();
        $this->assertSame(5, Asesmen::where('collective_batch_id', $batchId)->count());
    }
}

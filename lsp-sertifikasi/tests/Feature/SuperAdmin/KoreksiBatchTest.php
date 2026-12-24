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
            ->assertOk()->assertSee('Hapus peserta dari batch')->assertSee('Pilih yang masih Terdaftar')->assertSee('Ganti TUK batch');
    }

    public function test_hapus_peserta_terdaftar_beserta_akunnya(): void
    {
        [$batchId, $terdaftar, $lengkap] = $this->batch();
        $userIds = $terdaftar->pluck('user_id')->all();

        $this->jalankan([
            'aksi' => 'hapus_peserta_batch', 'batch_id' => $batchId,
            'asesmen_ids' => $terdaftar->pluck('id')->implode(','),
        ])->assertOk()->assertJson(['success' => true]);

        $this->assertSame(2, Asesmen::where('collective_batch_id', $batchId)->count());
        $this->assertSame(0, User::whereIn('id', $userIds)->count());
        $log = AuditLog::where('action', 'koreksi.hapus_peserta_batch')->firstOrFail();
        $this->assertCount(3, $log->properties['sebelum']['peserta']);
    }

    public function test_peserta_yang_keluar_setelah_lengkap_data_bisa_dihapus_dengan_peringatan(): void
    {
        [$batchId, , $lengkap] = $this->batch();
        $super = $this->super();

        $this->actingAs($super)->postJson(route('super-admin.koreksi.pratinjau'), [
            'aksi' => 'hapus_peserta_batch', 'batch_id' => $batchId, 'asesmen_ids' => (string) $lengkap->first()->id,
        ])->assertOk()->assertJson(['boleh' => true])
            ->assertJsonPath('peringatan.0', fn ($t) => str_contains($t, 'ikut terhapus permanen'));

        $this->jalankan([
            'aksi' => 'hapus_peserta_batch', 'batch_id' => $batchId, 'asesmen_ids' => (string) $lengkap->first()->id,
        ])->assertOk();
        $this->assertNull($lengkap->first()->fresh());
    }

    public function test_hapus_peserta_terjadwal_atau_berpembayaran_ditolak(): void
    {
        [$batchId, $terdaftar, $lengkap] = $this->batch();

        $this->makeScheduleFor(collect([$lengkap->first()]));
        $this->jalankan([
            'aksi' => 'hapus_peserta_batch', 'batch_id' => $batchId, 'asesmen_ids' => (string) $lengkap->first()->id,
        ])->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'jadwal'));

        Payment::create(['asesmen_id' => $terdaftar->first()->id, 'amount' => 1, 'method' => 'transfer', 'status' => 'pending']);
        $this->jalankan([
            'aksi' => 'hapus_peserta_batch', 'batch_id' => $batchId, 'asesmen_ids' => (string) $terdaftar->first()->id,
        ])->assertStatus(422);

        // Peserta dari batch lain tidak boleh ikut terhapus
        $lain = $this->makeBatch(1, false, 'registered')->first();
        $this->jalankan([
            'aksi' => 'hapus_peserta_batch', 'batch_id' => $batchId, 'asesmen_ids' => (string) $lain->id,
        ])->assertStatus(422);

        $this->assertSame(5, Asesmen::where('collective_batch_id', $batchId)->count());
        $this->assertNotNull($lain->fresh());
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

    public function test_ganti_tuk_ditolak_bila_sudah_dijadwalkan_atau_ditagih(): void
    {
        [$batchId, $terdaftar, , $tukLama] = $this->batch();
        $tukBaru = $this->makeTuk();

        $this->makeScheduleFor(collect([$terdaftar->first()]));
        $this->jalankan(['aksi' => 'tuk_batch', 'batch_id' => $batchId, 'tuk_id' => $tukBaru->id])->assertStatus(422);

        $terdaftar->first()->update(['schedule_id' => null, 'status' => 'registered']);
        Invoice::create([
            'invoice_number' => 'INV/X', 'sequence_number' => 1, 'invoice_year' => 2026, 'batch_ids' => [$batchId],
            'tuk_id' => $tukLama->id, 'issued_by' => $this->makeUserWithRole('bendahara')->id, 'issued_at' => now(),
            'recipient_name' => 'TUK', 'items' => [], 'total_amount' => 1, 'status' => 'draft',
        ]);
        $this->jalankan(['aksi' => 'tuk_batch', 'batch_id' => $batchId, 'tuk_id' => $tukBaru->id])
            ->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'invoice'));

        $this->assertSame(5, Asesmen::where('collective_batch_id', $batchId)->where('tuk_id', $tukLama->id)->count());
    }

    public function test_admin_biasa_tidak_bisa(): void
    {
        [$batchId, $terdaftar] = $this->batch();

        $this->actingAs($this->makeAdmin())->get(route('super-admin.koreksi.batch', $batchId))->assertForbidden();
        $this->actingAs($this->makeAdmin())->postJson(route('super-admin.koreksi.jalankan'), [
            'aksi' => 'hapus_peserta_batch', 'batch_id' => $batchId,
            'asesmen_ids' => $terdaftar->pluck('id')->implode(','), 'alasan' => 'alasan yang panjang',
        ])->assertForbidden();
        $this->assertSame(5, Asesmen::where('collective_batch_id', $batchId)->count());
    }
}

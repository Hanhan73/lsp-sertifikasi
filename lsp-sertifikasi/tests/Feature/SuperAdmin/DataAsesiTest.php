<?php

namespace Tests\Feature\SuperAdmin;

use App\Models\AplDuaJawaban;
use App\Models\AplSatu;
use App\Models\Asesmen;
use App\Models\AuditLog;
use App\Models\BeritaAcara;
use App\Models\BeritaAcaraAsesi;
use App\Models\FrAk03UmpanBalik;
use App\Models\Payment;
use App\Models\SkHasilUjikom;
use App\Models\SurveilansResponse;
use App\Models\User;
use App\Services\DataAsesiForm;
use App\Services\DataAsesiService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\MakesPraAsesmenFixtures;
use Tests\TestCase;

class DataAsesiTest extends TestCase
{
    use RefreshDatabase, MakesPraAsesmenFixtures;

    private User $super;

    protected function setUp(): void
    {
        parent::setUp();
        $this->super = $this->makeAdmin();
        $this->super->forceFill(['is_super_admin' => true])->save();
        $this->actingAs($this->super);
    }

    private function asesi(string $status = 'pra_asesmen_started'): Asesmen
    {
        return $this->makeBatch(1, false, $status)->first()->fresh();
    }

    private function versi(Asesmen $a, string $bagian): string
    {
        return app(DataAsesiService::class)->versi(app(DataAsesiForm::class)->fields($a->fresh(), $bagian));
    }

    private function kirim(Asesmen $a, string $bagian, array $d, array $lain = [])
    {
        return $this->post(route('super-admin.koreksi.data.simpan', [$a, $bagian]),
            ['d' => $d, 'versi' => $this->versi($a, $bagian), 'alasan' => 'permintaan resmi TUK'] + $lain, ['Accept' => 'application/json']);
    }

    private function cek(Asesmen $a, string $bagian, array $d, array $lain = [])
    {
        return $this->post(route('super-admin.koreksi.data.pratinjau', [$a, $bagian]),
            ['d' => $d, 'versi' => $this->versi($a, $bagian)] + $lain, ['Accept' => 'application/json']);
    }

    private function buatApl01(Asesmen $a): AplSatu
    {
        return AplSatu::create([
            'asesmen_id' => $a->id, 'nama_lengkap' => $a->full_name, 'nik' => '3201010101010001', 'tempat_lahir' => 'Bandung',
            'tanggal_lahir' => '2000-01-01', 'jenis_kelamin' => 'Laki-laki', 'kebangsaan' => 'Indonesia', 'alamat_rumah' => 'Jl. Lama',
            'email' => 'lama@example.test', 'tujuan_asesmen' => 'Sertifikasi', 'status' => 'submitted', 'submitted_at' => now(),
        ]);
    }

    /** Asesi dengan semua jenis data terisi. */
    private function asesiLengkap(): Asesmen
    {
        $a = $this->asesi('verified');
        $schedule = $this->makeScheduleFor(collect([$a]));
        $this->submitDocs($a);
        $apl01 = $this->buatApl01($a);
        $apl01->buktiKelengkapan()->create(['kategori' => 'administratif', 'nama_dokumen' => 'KTP', 'status' => 'Tidak Ada']);
        AplDuaJawaban::create(['apl_02_id' => $a->fresh()->apldua->id, 'elemen_id' => $a->skema->unitKompetensis->first()->elemens->first()->id, 'jawaban' => 'K']);
        $a->frak04()->create(['status' => 'submitted']);
        FrAk03UmpanBalik::create(['asesmen_id' => $a->id, 'schedule_id' => $schedule->id, 'submitted_at' => now(),
            'jawaban' => array_fill(0, 10, ['jawaban' => 'ya', 'catatan' => null])]);
        $ba = BeritaAcara::create(['schedule_id' => $schedule->id, 'tanggal_pelaksanaan' => today(), 'dibuat_oleh' => $this->super->id]);
        BeritaAcaraAsesi::create(['berita_acara_id' => $ba->id, 'asesmen_id' => $a->id, 'rekomendasi' => 'K']);
        $a->certificate()->create(['certificate_number' => 'SRT-1', 'issued_date' => today(), 'pdf_path' => 'x.pdf', 'generated_by' => $this->super->id]);
        Payment::create(['asesmen_id' => $a->id, 'amount' => 500000, 'method' => 'transfer', 'status' => 'pending']);
        SurveilansResponse::create(['asesmen_id' => $a->id, 'asesi_id' => $a->user_id, 'submitted_at' => now(),
            'ttd_petugas' => 'abc', 'diverifikasi_at' => now(),
            'jawaban' => ['nama' => 'X', 'ada_kendala' => 'Tidak', 'penerapan' => array_fill(0, 8, 4), 'manfaat' => array_fill(0, 5, 4),
                'kompetensi_ditingkatkan' => ['Pelayanan administrasi'], 'pernyataan' => true]]);

        return $a->fresh();
    }

    public function test_semua_bagian_terbuka_dan_kirim_ulang_apa_adanya_tidak_mengubah_apa_pun(): void
    {
        $a = $this->asesiLengkap();

        foreach (DataAsesiForm::BAGIAN as $bagian => [$nama]) {
            $this->get(route('super-admin.koreksi.data', [$a, $bagian]))->assertOk()->assertSee($nama);

            $fields = app(DataAsesiForm::class)->fields($a, $bagian);
            if ($bagian !== 'ujian') {
                $this->assertNotEmpty($fields, $bagian);
            }
            $this->cek($a, $bagian, array_map(fn ($f) => $f['tipe'] === 'hapus' ? null : $f['nilai'], $fields))
                ->assertOk()->assertJsonPath('tolak.0', 'Tidak ada perubahan.');
        }
        $this->get(route('super-admin.koreksi.data', [$a, 'ngawur']))->assertNotFound();
        $this->get(route('super-admin.koreksi.asesi', $a))->assertOk()->assertSee('Ubah semua data asesi');
    }

    public function test_bagian_yang_belum_ada_datanya_tetap_terbuka(): void
    {
        $a = $this->asesi();
        $this->get(route('super-admin.koreksi.data', [$a, 'apl01']))->assertOk()->assertSee('Belum ada data');
    }

    public function test_admin_biasa_ditolak(): void
    {
        $a = $this->asesi();
        $this->actingAs($this->makeAdmin());
        $this->get(route('super-admin.koreksi.data', $a))->assertForbidden();
        $this->kirim($a, 'biodata', ['full_name' => 'Diretas'])->assertForbidden();
        $this->assertNotSame('Diretas', $a->fresh()->full_name);
    }

    public function test_dummy_ditolak(): void
    {
        $a = $this->asesi();
        $a->user->forceFill(['is_dummy' => true])->save();
        $this->kirim($a, 'biodata', ['full_name' => 'Nama Baru'])->assertStatus(422);
        $this->assertNotSame('Nama Baru', $a->fresh()->full_name);
    }

    public function test_biodata_disamakan_ke_akun_dan_dokumen(): void
    {
        $a = $this->asesi();
        $this->submitDocs($a);
        $this->buatApl01($a);

        $this->kirim($a, 'biodata', ['full_name' => 'Nama Benar', 'gender' => 'P', 'birth_date' => '1999-12-31', 'nik' => '3201010101010009'], ['samakan' => 1])->assertOk();

        $a = $a->fresh();
        $this->assertSame('Nama Benar', $a->full_name);
        $this->assertSame('Nama Benar', $a->user->name);
        $this->assertSame('Nama Benar', $a->aplsatu->nama_lengkap);
        $this->assertSame('Perempuan', $a->aplsatu->jenis_kelamin);
        $this->assertSame('1999-12-31', $a->aplsatu->tanggal_lahir->toDateString());
        $this->assertSame('Nama Benar', $a->frak01->nama_asesi);
        $this->assertNull($a->frak01->nama_ttd_asesi);

        $log = AuditLog::where('action', 'koreksi.data_asesi')->firstOrFail();
        $this->assertSame('permintaan resmi TUK', $log->properties['alasan']);
        $this->assertSame('Nama Benar', $log->properties['sesudah']['Nama lengkap [full_name]']);
    }

    public function test_tanpa_samakan_dokumen_lain_tetap(): void
    {
        $a = $this->asesi();
        $lama = $this->buatApl01($a)->nama_lengkap;
        $this->kirim($a, 'biodata', ['full_name' => 'Nama Benar'])->assertOk();
        $this->assertSame($lama, $a->fresh()->aplsatu->nama_lengkap);
    }

    public function test_hanya_yang_berubah_yang_divalidasi(): void
    {
        $a = $this->asesi();
        $a->update(['nik' => '123', 'education' => 'Diploma 4']);

        $this->kirim($a, 'biodata', ['nik' => '123', 'education' => 'Diploma 4', 'phone' => '0812'])->assertOk();
        $this->assertSame('0812', $a->fresh()->phone);

        $this->kirim($a, 'biodata', ['nik' => '456'])->assertStatus(422)->assertJsonPath('errors.nik.0', 'NIK harus 16 digit angka.');
        $this->kirim($a, 'biodata', ['full_name' => ''])->assertStatus(422)->assertJsonPath('errors.full_name.0', 'Nama lengkap tidak boleh kosong.');
        $this->kirim($a, 'biodata', ['phone' => str_repeat('1', 16)])->assertStatus(422)->assertJsonPath('errors.phone.0', 'No. HP maksimal 15 karakter.');
    }

    public function test_nik_dipakai_asesi_lain_ditolak(): void
    {
        [$a, $b] = $this->makeBatch(2, false, 'pra_asesmen_started')->all();
        $b->update(['nik' => '3201010101010009']);
        $this->kirim($a, 'biodata', ['nik' => '3201010101010009'])->assertStatus(422);
        $this->assertNull($a->fresh()->nik);
    }

    public function test_halaman_basi_dan_tanpa_alasan_ditolak(): void
    {
        $a = $this->asesi();
        $versi = $this->versi($a, 'biodata');
        $a->update(['phone' => '0899']);
        $url = route('super-admin.koreksi.data.simpan', [$a, 'biodata']);

        $this->postJson($url, ['d' => ['full_name' => 'X'], 'versi' => $versi, 'alasan' => 'alasan yang panjang'])
            ->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'Muat ulang'));
        $this->postJson($url, ['d' => ['full_name' => 'X'], 'versi' => $this->versi($a, 'biodata')])->assertStatus(422);
        $this->assertNotSame('X', $a->fresh()->full_name);
    }

    public function test_unggah_berkas_baru(): void
    {
        Storage::fake('public_html');
        $a = $this->asesi();

        $this->kirim($a, 'biodata', ['ktp_path' => UploadedFile::fake()->create('ktp.pdf', 50, 'application/pdf')])->assertOk();
        Storage::disk('public_html')->assertExists($a->fresh()->ktp_path);

        $lama = $a->fresh()->ktp_path;
        $this->kirim($a, 'biodata', ['ktp_path' => UploadedFile::fake()->create('virus.exe', 50)])->assertStatus(422);
        $this->assertSame($lama, $a->fresh()->ktp_path);
    }

    public function test_akun_ganti_email_dan_password(): void
    {
        Notification::fake();
        $a = $this->asesi();
        DB::table('sessions')->insert(['id' => 's1', 'user_id' => $a->user_id, 'payload' => '', 'last_activity' => time()]);

        $this->kirim($a, 'akun', ['email' => 'baru@example.test', 'password' => 'rahasia-baru'])->assertOk();

        $u = $a->user->fresh();
        $this->assertSame('baru@example.test', $u->email);
        $this->assertNull($u->email_verified_at);
        $this->assertNull($u->password_changed_at);
        $this->assertTrue(Hash::check('rahasia-baru', $u->password));
        $this->assertSame(0, DB::table('sessions')->where('user_id', $u->id)->count());
        Notification::assertSentTimes(\App\Notifications\VerifyEmail::class, 1);
        $this->assertStringNotContainsString('rahasia-baru', AuditLog::where('action', 'koreksi.data_asesi')->get()->toJson());

        $this->kirim($a, 'akun', ['email' => $this->super->email])->assertStatus(422);
    }

    public function test_akun_bukan_asesi_ditolak(): void
    {
        $a = $this->asesi();
        $a->update(['user_id' => $this->makeAdmin()->id]);
        $this->kirim($a, 'akun', ['password' => 'rahasia-baru'])->assertStatus(422);
    }

    public function test_hasil_resmi_dan_berita_acara_selalu_sama(): void
    {
        $a = $this->asesiLengkap();
        $a->update(['result' => 'kompeten', 'status' => 'certified']);
        SkHasilUjikom::create(['collective_batch_id' => $a->collective_batch_id, 'nomor_sk' => 'SK-9', 'tanggal_pleno' => today(),
            'tempat_dikeluarkan' => 'Bandung', 'status' => 'approved', 'created_by' => $this->super->id]);

        $cek = $this->cek($a, 'hasil', ['result' => 'belum_kompeten'])->assertOk()->json();
        $this->assertStringContainsString('SK-9', implode(' ', $cek['peringatan']));

        $this->kirim($a, 'hasil', ['result' => 'belum_kompeten'])->assertOk();
        $a = $a->fresh();
        $this->assertSame(['belum_kompeten', 'BK', 'assessed'], [$a->result, $a->beritaAcaraAsesi->rekomendasi, $a->status]);

        $this->kirim($a, 'hasil', ['ba_rekomendasi' => 'K'])->assertOk();
        $a = $a->fresh();
        $this->assertSame(['kompeten', 'K', 'certified'], [$a->result, $a->beritaAcaraAsesi->rekomendasi, $a->status]);

        $a->update(['result' => null]);
        $this->kirim($a, 'hasil', ['result' => 'kompeten', 'ba_rekomendasi' => 'BK'])->assertStatus(422);
    }

    public function test_status_dan_pembayaran(): void
    {
        $a = $this->asesiLengkap();
        $this->kirim($a, 'proses', ['status' => 'pre_assessment_completed'])->assertOk();
        $this->assertSame('pre_assessment_completed', $a->fresh()->status);

        $b = $a->payments->first();
        $this->kirim($a, 'pembayaran', ["bayar_{$b->id}_amount" => '1530650', "bayar_{$b->id}_status" => 'verified', 'fee_amount' => '1020500'])->assertOk();
        $b = $b->fresh();
        $this->assertSame(['1530650.00', 'verified', $this->super->id], [$b->amount, $b->status, $b->verified_by]);
        $this->assertSame('1020500.00', $a->fresh()->fee_amount);
    }

    public function test_dokumen_dan_jawaban(): void
    {
        $a = $this->asesiLengkap();

        $this->kirim($a, 'apl02', ["jawaban_{$a->apldua->jawabans->first()->id}_jawaban" => 'BK', 'status' => 'draft'])->assertOk();
        $this->assertSame('BK', $a->fresh()->apldua->jawabans->first()->jawaban);
        $this->assertNull($a->fresh()->apldua->submitted_at);

        $this->kirim($a, 'frak03', ['p3_jawaban' => 'tidak', 'c3_jawaban' => 'kurang jelas'])->assertOk();
        $this->assertSame(['jawaban' => 'tidak', 'catatan' => 'kurang jelas'], $a->fresh()->frAk03->jawaban[3]);
        $this->assertSame('ya', $a->fresh()->frAk03->jawaban[2]['jawaban']);

        $this->kirim($a, 'frak01', ['bukti_observasi_langsung' => '1'])->assertOk();
        $this->assertTrue($a->fresh()->frak01->bukti_observasi_langsung);
    }

    public function test_surveilans_dihitung_ulang_dan_verifikasi_batal(): void
    {
        $a = $this->asesiLengkap();
        $this->kirim($a, 'surveilans', [
            'penerapan_0_jawaban' => '5',
            'kompetensi_ditingkatkan_jawaban' => ['', 'Komunikasi bisnis', 'Administrasi perkantoran'],
        ])->assertOk();

        $s = $a->fresh()->surveilans;
        $this->assertSame(5, $s->jawaban['penerapan'][0]);
        $this->assertSame(['Administrasi perkantoran', 'Komunikasi bisnis'], $s->jawaban['kompetensi_ditingkatkan']);
        $this->assertTrue($s->jawaban['pernyataan']);
        $this->assertSame(4.13, $s->rata_penerapan);
        $this->assertNull($s->diverifikasi_at);
        $this->assertNull($s->ttd_petugas);
    }
}

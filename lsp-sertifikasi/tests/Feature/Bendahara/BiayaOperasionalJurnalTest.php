<?php

namespace Tests\Feature\Bendahara;

use App\Models\BiayaOperasional;
use App\Models\ChartOfAccount;
use App\Models\JournalEntry;
use App\Models\JournalEntryLine;
use Database\Seeders\ChartOfAccountSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\MakesPraAsesmenFixtures;
use Tests\TestCase;

/**
 * Biaya operasional harus selalu punya jurnal yang cocok (Dr. 5-002 / Cr. 1-002),
 * karena laporan keuangan membaca beban operasional dari jurnal.
 */
class BiayaOperasionalJurnalTest extends TestCase
{
    use RefreshDatabase, MakesPraAsesmenFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->seed(ChartOfAccountSeeder::class);
    }

    private function payload(array $extra = []): array
    {
        return array_merge([
            'tanggal'       => '2026-03-13',
            'uraian'        => 'Konsumsi rapat',
            'tipe_penerima' => 'manual',
            'nama_penerima' => 'Toko Sejahtera',
            'tarif'         => 150000,
            'jumlah'        => 2,
        ], $extra);
    }

    /** @return array{entries: \Illuminate\Support\Collection, debit5002: int, kredit1002: int} */
    private function jurnal(int $biayaId): array
    {
        $entries = JournalEntry::where('ref_type', BiayaOperasional::class)->where('ref_id', $biayaId)->get();
        $lines   = JournalEntryLine::whereIn('journal_entry_id', $entries->pluck('id'))->with('akun')->get();

        return [
            'entries'    => $entries,
            'debit5002'  => (int) $lines->where('akun.kode', '5-002')->sum('debit'),
            'kredit1002' => (int) $lines->where('akun.kode', '1-002')->sum('kredit'),
        ];
    }

    public function test_simpan_membuat_jurnal(): void
    {
        $this->actingAs($this->makeUserWithRole('bendahara'))
            ->post(route('bendahara.biaya-operasional.store'), $this->payload())
            ->assertRedirect(route('bendahara.biaya-operasional.index'))->assertSessionHasNoErrors();

        $biaya = BiayaOperasional::firstOrFail();
        $j     = $this->jurnal($biaya->id);
        $this->assertCount(1, $j['entries']);
        $this->assertSame('2026-03-13', $j['entries']->first()->tanggal->toDateString());
        $this->assertSame(300000, $j['debit5002']);
        $this->assertSame(300000, $j['kredit1002']);
    }

    public function test_simpan_dibatalkan_kalau_jurnal_gagal(): void
    {
        ChartOfAccount::where('kode', '5-002')->delete(); // akun beban hilang → jurnal pasti gagal

        $this->actingAs($this->makeUserWithRole('bendahara'))
            ->post(route('bendahara.biaya-operasional.store'), $this->payload([
                'bukti_transaksi' => UploadedFile::fake()->create('transfer.pdf', 50, 'application/pdf'),
            ]))
            ->assertSessionHas('error');

        $this->assertSame(0, BiayaOperasional::count(), 'Biaya tanpa jurnal tidak boleh tersimpan');
        $this->assertSame([], Storage::disk('public')->allFiles(), 'File bukti yang terlanjur diunggah dibuang');
    }

    public function test_edit_membuat_ulang_jurnal_sesuai_nominal_dan_tanggal_baru(): void
    {
        $bendahara = $this->makeUserWithRole('bendahara');
        $this->actingAs($bendahara)->post(route('bendahara.biaya-operasional.store'), $this->payload());
        $biaya = BiayaOperasional::firstOrFail();

        $this->actingAs($bendahara)
            ->put(route('bendahara.biaya-operasional.update', $biaya), $this->payload([
                'tanggal' => '2026-05-02', 'tarif' => 200000, 'jumlah' => 3,
            ]))
            ->assertRedirect(route('bendahara.biaya-operasional.index'))->assertSessionHasNoErrors();

        $j = $this->jurnal($biaya->id);
        $this->assertCount(1, $j['entries'], 'Jurnal lama diganti, bukan ditambah');
        $this->assertSame('2026-05-02', $j['entries']->first()->tanggal->toDateString());
        $this->assertSame(600000, $j['debit5002']);
        $this->assertSame(600000, $j['kredit1002']);
    }

    public function test_hapus_menghapus_data_jurnal_dan_file(): void
    {
        $bendahara = $this->makeUserWithRole('bendahara');
        $this->actingAs($bendahara)->post(route('bendahara.biaya-operasional.store'), $this->payload([
            'bukti_transaksi' => UploadedFile::fake()->image('transfer.jpg'),
        ]));
        $biaya = BiayaOperasional::firstOrFail();
        $file  = $biaya->bukti_transaksi;
        Storage::disk('public')->assertExists($file);

        $this->actingAs($bendahara)
            ->delete(route('bendahara.biaya-operasional.destroy', $biaya))
            ->assertRedirect(route('bendahara.biaya-operasional.index'))->assertSessionHas('success');

        $this->assertSame(0, BiayaOperasional::count());
        $this->assertCount(0, $this->jurnal($biaya->id)['entries']);
        $this->assertSame(0, JournalEntryLine::count());
        Storage::disk('public')->assertMissing($file);
    }

    public function test_nomor_jurnal_tidak_bentrok_setelah_ada_jurnal_dihapus(): void
    {
        $bendahara = $this->makeUserWithRole('bendahara');
        foreach (['2026-01-10', '2026-01-11'] as $tgl) {
            $this->actingAs($bendahara)->post(route('bendahara.biaya-operasional.store'), $this->payload(['tanggal' => $tgl]));
        }
        // Hapus yang pertama → dulu nomor berikutnya = jumlah+1 = nomor milik jurnal kedua (unique gagal)
        $this->actingAs($bendahara)->delete(route('bendahara.biaya-operasional.destroy', BiayaOperasional::orderBy('id')->first()));

        $this->actingAs($bendahara)->post(route('bendahara.biaya-operasional.store'), $this->payload(['tanggal' => '2026-01-12']))
            ->assertSessionHasNoErrors()->assertSessionMissing('error');

        $this->assertSame(2, BiayaOperasional::count());
        $this->assertSame(2, JournalEntry::where('ref_type', BiayaOperasional::class)->count());
        $this->assertSame(JournalEntry::count(), JournalEntry::distinct()->count('nomor'));
    }

    public function test_perintah_sinkron_hanya_menampilkan_tanpa_perbaiki_lalu_membuat_jurnal_dengan_perbaiki(): void
    {
        $bendahara = $this->makeUserWithRole('bendahara');
        // Data lama tanpa jurnal (seperti di production) + satu yang jurnalnya tidak cocok
        $hilang = BiayaOperasional::create($this->payload([
            'tanggal' => '2026-01-30', 'nomor' => 'OPS-2026-001', 'total' => 300000, 'created_by' => $bendahara->id,
        ]));
        $this->actingAs($bendahara)->post(route('bendahara.biaya-operasional.store'), $this->payload(['tanggal' => '2026-02-02']));
        $beda = BiayaOperasional::latest('id')->firstOrFail();
        $beda->updateQuietly(['total' => 999000]); // seolah diedit sebelum ada sinkron jurnal

        $this->artisan('keuangan:sinkron-biaya-ops')
            ->expectsOutputToContain('Hilang: 1 | Beda: 1')
            ->expectsOutputToContain('Belum ada yang diubah')
            ->assertSuccessful();
        $this->assertCount(0, $this->jurnal($hilang->id)['entries'], 'Tanpa --perbaiki tidak ada yang diubah');

        $this->artisan('keuangan:sinkron-biaya-ops', ['--perbaiki' => true])
            ->expectsConfirmation('Buat/buat ulang jurnal untuk 2 biaya operasional?', 'yes')
            ->expectsOutputToContain('Berhasil: 2 | Gagal: 0')
            ->assertSuccessful();

        $j = $this->jurnal($hilang->id);
        $this->assertCount(1, $j['entries']);
        $this->assertSame('2026-01-30', $j['entries']->first()->tanggal->toDateString());
        $this->assertSame($bendahara->id, $j['entries']->first()->created_by);
        $this->assertSame(999000, $this->jurnal($beda->id)['debit5002']);
        $this->assertCount(1, $this->jurnal($beda->id)['entries']);

        $this->artisan('keuangan:sinkron-biaya-ops')
            ->expectsOutputToContain('Semua biaya operasional sudah punya jurnal yang cocok')
            ->assertSuccessful();
    }
}

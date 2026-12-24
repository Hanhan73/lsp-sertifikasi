<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Direktori Sistem Manajemen Mutu.
 *
 * Jenis lama → baru:
 *   arsip, dokumen_mutu → dokumen (kategori teks dipindah ke master kategori_dokumen_mutu)
 *   pedoman             → pedoman (status: berlaku)
 *
 * file_path tidak diubah & file fisik tidak dipindah: dokumen lama tetap berada di
 * storage/app/private/manajer-mutu/arsip|dokumen_mutu/... dan tetap bisa dibuka.
 * Kolom teks `kategori` dibiarkan (nullable) sebagai cadangan; kode baru tidak memakainya.
 *
 * down() TIDAK bisa mengembalikan persis:
 *   - asal dokumen (arsip atau dokumen_mutu) tidak tercatat → semua `dokumen` menjadi `dokumen_mutu`;
 *   - status Berlaku/Tidak Berlaku hilang;
 *   - dokumen MUK, TUK, Skema tetap ada di tabel (tidak dihapus), hanya tidak tampil di kode lama.
 * Nama kategori dari master ditulis balik ke kolom teks `kategori` sebelum master dihapus.
 */
return new class extends Migration
{
    private const TABEL = 'dokumen_manajer_mutu';

    public function up(): void
    {
        Schema::table(self::TABEL, function (Blueprint $table) {
            $table->string('kategori', 255)->nullable()->change();
        });

        Schema::table(self::TABEL, function (Blueprint $table) {
            $table->string('status', 20)->nullable()->after('jenis')->index();
            $table->foreignId('kategori_id')->nullable()->after('kategori')
                ->constrained('kategori_dokumen_mutu')->restrictOnDelete();
        });

        DB::transaction(function () {
            $this->pindahkanKategori();

            DB::table(self::TABEL)->whereIn('jenis', ['arsip', 'dokumen_mutu'])->update(['jenis' => 'dokumen']);
            DB::table(self::TABEL)->where('jenis', 'pedoman')->update(['status' => 'berlaku']);
        });
    }

    public function down(): void
    {
        DB::transaction(function () {
            // Tulis balik nama kategori dari master ke kolom teks.
            $master = DB::table('kategori_dokumen_mutu')->pluck('nama', 'id');
            DB::table(self::TABEL)->whereNotNull('kategori_id')->orderBy('id')
                ->each(function ($row) use ($master) {
                    DB::table(self::TABEL)->where('id', $row->id)
                        ->update(['kategori' => $master[$row->kategori_id] ?? ($row->kategori ?: 'Tanpa Kategori')]);
                });
            DB::table(self::TABEL)->whereNull('kategori')->update(['kategori' => 'Tanpa Kategori']);

            DB::table(self::TABEL)->where('jenis', 'dokumen')->update(['jenis' => 'dokumen_mutu']);
        });

        Schema::table(self::TABEL, function (Blueprint $table) {
            $table->dropConstrainedForeignId('kategori_id');
            $table->dropIndex([ 'status' ]);
            $table->dropColumn('status');
        });

        Schema::table(self::TABEL, function (Blueprint $table) {
            $table->string('kategori', 255)->nullable(false)->change();
        });
    }

    /**
     * Kategori teks arsip & dokumen_mutu → master. Ejaan yang hanya beda huruf besar/kecil
     * atau spasi digabung; nama yang dipakai = ejaan terbanyak (seri: yang paling dulu dipakai).
     */
    private function pindahkanKategori(): void
    {
        $rows = DB::table(self::TABEL)
            ->whereIn('jenis', ['arsip', 'dokumen_mutu'])
            ->whereNotNull('kategori')
            ->orderBy('id')
            ->get(['id', 'kategori']);

        $kelompok = [];
        foreach ($rows as $row) {
            $nama = trim(preg_replace('/\s+/u', ' ', (string) $row->kategori));
            if ($nama === '') {
                continue;
            }
            $kunci = mb_strtolower($nama);
            $kelompok[$kunci]['ids'][]      = $row->id;
            $kelompok[$kunci]['ejaan'][$nama] = ($kelompok[$kunci]['ejaan'][$nama] ?? 0) + 1;
        }

        $sekarang = now();
        foreach ($kelompok as $kunci => $k) {
            // arsort stabil (PHP 8): seri tetap urut kemunculan pertama.
            arsort($k['ejaan']);
            $nama = (string) array_key_first($k['ejaan']);

            $id = DB::table('kategori_dokumen_mutu')
                ->whereRaw('LOWER(nama) = ?', [$kunci])
                ->value('id')
                ?? DB::table('kategori_dokumen_mutu')->insertGetId([
                    'nama' => mb_substr($nama, 0, 100), 'created_at' => $sekarang, 'updated_at' => $sekarang,
                ]);

            foreach (array_chunk($k['ids'], 500) as $ids) {
                DB::table(self::TABEL)->whereIn('id', $ids)->update(['kategori_id' => $id]);
            }
        }
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * MUK disusun Tahun → Skema (diketik manual, tidak terhubung ke tabel skemas) → Folder → File.
 * File tetap di dokumen_manajer_mutu (jenis 'muk') dan menunjuk ke folder lewat muk_folder_id.
 *
 * MUK lama dipindahkan, tidak ada yang dihapus:
 *   tahun  = tahun dari tanggal_dokumen
 *   skema  = nama skema lama (skemas.name), atau "Tanpa Skema"
 *   folder = "Lainnya"
 *   status tahun = Berlaku kalau ada MUK lama di tahun itu yang Berlaku
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('muk_tahun', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('tahun')->unique();
            $table->string('status', 20)->default('berlaku');
            $table->timestamps();
        });

        Schema::create('muk_skema', function (Blueprint $table) {
            $table->id();
            $table->foreignId('muk_tahun_id')->constrained('muk_tahun')->restrictOnDelete();
            $table->string('nama');
            $table->timestamps();
            $table->unique(['muk_tahun_id', 'nama']);
        });

        Schema::create('muk_folder', function (Blueprint $table) {
            $table->id();
            $table->foreignId('muk_skema_id')->constrained('muk_skema')->restrictOnDelete();
            $table->string('nama');
            $table->timestamps();
            $table->unique(['muk_skema_id', 'nama']);
        });

        Schema::table('dokumen_manajer_mutu', function (Blueprint $table) {
            $table->foreignId('muk_folder_id')->nullable()->after('skema_id')
                ->constrained('muk_folder')->restrictOnDelete();
            $table->unsignedInteger('urutan')->nullable()->after('muk_folder_id');
        });

        $this->pindahkanMukLama();
    }

    private function pindahkanMukLama(): void
    {
        $rows = DB::table('dokumen_manajer_mutu as d')
            ->leftJoin('skemas as s', 's.id', '=', 'd.skema_id')
            ->where('d.jenis', 'muk')
            ->orderBy('d.id')
            ->get(['d.id', 'd.tanggal_dokumen', 'd.status', 's.name as skema']);

        if ($rows->isEmpty()) {
            return;
        }

        $now     = now();
        $tahunId = [];
        $skemaId = [];
        $folder  = [];

        foreach ($rows->groupBy(fn ($r) => (int) substr((string) $r->tanggal_dokumen, 0, 4)) as $tahun => $isi) {
            $tahunId[$tahun] = DB::table('muk_tahun')->insertGetId([
                'tahun'      => $tahun,
                'status'     => $isi->contains('status', 'berlaku') ? 'berlaku' : 'tidak_berlaku',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        foreach ($rows as $r) {
            $tahun = (int) substr((string) $r->tanggal_dokumen, 0, 4);
            $nama  = trim((string) $r->skema) !== '' ? trim($r->skema) : 'Tanpa Skema';
            $kunci = $tahun . '|' . mb_strtolower($nama);

            if (! isset($skemaId[$kunci])) {
                $skemaId[$kunci] = DB::table('muk_skema')->insertGetId([
                    'muk_tahun_id' => $tahunId[$tahun], 'nama' => $nama, 'created_at' => $now, 'updated_at' => $now,
                ]);
                $folder[$kunci] = DB::table('muk_folder')->insertGetId([
                    'muk_skema_id' => $skemaId[$kunci], 'nama' => 'Lainnya', 'created_at' => $now, 'updated_at' => $now,
                ]);
            }

            DB::table('dokumen_manajer_mutu')->where('id', $r->id)->update(['muk_folder_id' => $folder[$kunci]]);
        }
    }

    public function down(): void
    {
        Schema::table('dokumen_manajer_mutu', function (Blueprint $table) {
            $table->dropConstrainedForeignId('muk_folder_id');
            $table->dropColumn('urutan');
        });
        Schema::dropIfExists('muk_folder');
        Schema::dropIfExists('muk_skema');
        Schema::dropIfExists('muk_tahun');
    }
};

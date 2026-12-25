<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Honor yang sudah dibayar sebelum sistem dipakai ("honor historis").
 *  - honor_payments.is_historis: dicatat bendahara, langsung berstatus dikonfirmasi.
 *  - honor_payment_details: jadwal boleh kosong (asesmen lama tidak ada di sistem), dan
 *    tanggal/skema/TUK disimpan apa adanya sehingga bisa diubah bendahara.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('honor_payments', function (Blueprint $table) {
            $table->boolean('is_historis')->default(false)->after('status');
            $table->text('catatan')->nullable()->after('is_historis');
        });

        Schema::table('honor_payment_details', function (Blueprint $table) {
            $table->unsignedBigInteger('schedule_id')->nullable()->change();
            $table->date('tanggal_asesmen')->nullable()->after('schedule_id');
            $table->string('skema_nama')->nullable()->after('tanggal_asesmen');
            $table->string('tuk_nama')->nullable()->after('skema_nama');
        });
    }

    public function down(): void
    {
        if (DB::table('honor_payment_details')->whereNull('schedule_id')->exists()) {
            throw new RuntimeException(
                'Masih ada rincian honor historis tanpa jadwal. Hapus honor historis tersebut dulu sebelum rollback.'
            );
        }

        Schema::table('honor_payment_details', function (Blueprint $table) {
            $table->dropColumn(['tanggal_asesmen', 'skema_nama', 'tuk_nama']);
            $table->unsignedBigInteger('schedule_id')->nullable(false)->change();
        });

        Schema::table('honor_payments', function (Blueprint $table) {
            $table->dropColumn(['is_historis', 'catatan']);
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Uang harian asesor per jadwal dalam kwitansi honor (opsional, dipilih bendahara).
 * - subtotal tetap = honor saja (jumlah_asesi × honor_per_asesi), supaya laporan honor per skema tidak tercampur.
 * - honor_payments.total = jumlah subtotal + jumlah uang_harian.
 * Kwitansi lama otomatis uang_harian = 0, jadi tidak berubah.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('honor_payment_details', function (Blueprint $table) {
            $table->unsignedInteger('uang_harian_per_hari')->nullable()->after('subtotal');
            $table->unsignedSmallInteger('uang_harian_hari')->nullable()->after('uang_harian_per_hari');
            $table->unsignedBigInteger('uang_harian')->default(0)->after('uang_harian_hari'); // per_hari × hari
        });
    }

    public function down(): void
    {
        Schema::table('honor_payment_details', function (Blueprint $table) {
            $table->dropColumn(['uang_harian_per_hari', 'uang_harian_hari', 'uang_harian']);
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Bukti pendapatan luar boleh berupa invoice & kwitansi yang dibuat di sistem,
 * jadi file upload tidak lagi wajib. Data lama tidak berubah.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pendapatan_luar', function (Blueprint $table) {
            $table->string('bukti_path', 500)->nullable()->change();
            $table->string('bukti_name', 255)->nullable()->change();
        });
    }

    public function down(): void
    {
        // Baris tanpa file diisi penanda dulu supaya kolom bisa kembali NOT NULL.
        DB::table('pendapatan_luar')->whereNull('bukti_path')->update(['bukti_path' => '', 'bukti_name' => '']);

        Schema::table('pendapatan_luar', function (Blueprint $table) {
            $table->string('bukti_path', 500)->nullable(false)->change();
            $table->string('bukti_name', 255)->nullable(false)->change();
        });
    }
};

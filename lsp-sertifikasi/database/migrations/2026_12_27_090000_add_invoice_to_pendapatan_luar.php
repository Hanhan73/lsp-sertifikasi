<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Invoice & kwitansi untuk pendapatan luar asesmen. Semua kolom boleh kosong:
 * pendapatan lama tetap seperti semula sampai bendahara mengisi data invoice-nya.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pendapatan_luar', function (Blueprint $table) {
            $table->string('invoice_nomor', 100)->nullable()->unique()->after('catatan');
            $table->date('invoice_tanggal')->nullable()->after('invoice_nomor');
            $table->string('penerima_nama', 255)->nullable()->after('invoice_tanggal');
            $table->text('penerima_alamat')->nullable()->after('penerima_nama');
            $table->json('invoice_items')->nullable()->after('penerima_alamat');
            $table->text('invoice_catatan')->nullable()->after('invoice_items');
            $table->string('kwitansi_keterangan', 500)->nullable()->after('invoice_catatan');
        });
    }

    public function down(): void
    {
        Schema::table('pendapatan_luar', function (Blueprint $table) {
            $table->dropUnique(['invoice_nomor']);
            $table->dropColumn([
                'invoice_nomor', 'invoice_tanggal', 'penerima_nama', 'penerima_alamat',
                'invoice_items', 'invoice_catatan', 'kwitansi_keterangan',
            ]);
        });
    }
};

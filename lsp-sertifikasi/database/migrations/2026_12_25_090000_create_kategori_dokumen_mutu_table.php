<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Master kategori untuk Direktori > Dokumen (modul Manajer Mutu).
 * Kembar beda huruf besar/kecil dicegah di aplikasi; unique di sini sebagai pengaman.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kategori_dokumen_mutu', function (Blueprint $table) {
            $table->id();
            $table->string('nama', 100)->unique();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kategori_dokumen_mutu');
    }
};

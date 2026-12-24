<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dokumen_manajer_mutu', function (Blueprint $table) {
            $table->id();
            $table->string('jenis')->index();
            $table->string('nama_dokumen');
            $table->string('kategori')->index();
            $table->date('tanggal_dokumen');
            $table->string('file_path');
            $table->string('file_name');
            $table->string('file_mime');
            $table->unsignedBigInteger('file_size');
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dokumen_manajer_mutu');
    }
};

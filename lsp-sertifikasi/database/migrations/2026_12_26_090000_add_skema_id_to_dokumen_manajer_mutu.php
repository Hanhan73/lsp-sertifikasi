<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * MUK terhubung ke skema. Nullable: MUK lama belum punya skema dan tampil di tab
 * "Belum ada skema" sampai diedit. Skema dihapus → MUK tetap ada, skema_id jadi null.
 * Jenis baru "dokumen-mutu" tidak perlu kolom baru.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dokumen_manajer_mutu', function (Blueprint $table) {
            $table->foreignId('skema_id')->nullable()->after('kategori_id')
                ->constrained('skemas')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('dokumen_manajer_mutu', function (Blueprint $table) {
            $table->dropConstrainedForeignId('skema_id');
        });
    }
};

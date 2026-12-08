<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('surveilans_responses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('asesmen_id')->unique()->constrained('asesmens')->cascadeOnDelete();
            $table->foreignId('asesi_id')->nullable()->constrained('users')->nullOnDelete();

            // Seluruh jawaban (key mengikuti config/surveilans.php)
            $table->json('jawaban');

            // Kolom ringkas untuk rekap
            $table->string('status_pekerjaan')->nullable();
            $table->string('kesesuaian_pekerjaan')->nullable();
            $table->string('relevansi')->nullable();
            $table->boolean('ada_kendala')->nullable();
            $table->string('butuh_pelatihan_lanjutan')->nullable();
            $table->decimal('rata_penerapan', 3, 2)->nullable();
            $table->decimal('rata_manfaat', 3, 2)->nullable();

            // Verifikasi & tanda tangan petugas (admin)
            $table->string('petugas_surveilans')->nullable();
            $table->foreignId('petugas_id')->nullable()->constrained('users')->nullOnDelete();
            $table->longText('ttd_petugas')->nullable();      // base64 PNG
            $table->timestamp('diverifikasi_at')->nullable(); // null = menunggu verifikasi

            $table->timestamp('submitted_at')->nullable(); // pertama kali submit
            $table->timestamps();                          // updated_at = terakhir diubah
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('surveilans_responses');
    }
};

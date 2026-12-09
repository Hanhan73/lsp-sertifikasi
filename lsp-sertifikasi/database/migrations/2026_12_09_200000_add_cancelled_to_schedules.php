<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Jadwal yang sudah disetujui bisa dibatalkan super admin (Koreksi Data).
 * Dibatalkan, bukan dihapus, supaya nomor surat tugasnya tetap tercatat.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE schedules MODIFY approval_status ENUM('pending_approval','approved','rejected','cancelled') NOT NULL DEFAULT 'pending_approval'");

        Schema::table('schedules', function (Blueprint $table) {
            $table->timestamp('cancelled_at')->nullable()->after('rejected_at');
            $table->foreignId('cancelled_by')->nullable()->after('cancelled_at')->constrained('users')->nullOnDelete();
            $table->text('cancel_reason')->nullable()->after('cancelled_by');
        });
    }

    public function down(): void
    {
        Schema::table('schedules', function (Blueprint $table) {
            $table->dropConstrainedForeignId('cancelled_by');
            $table->dropColumn(['cancelled_at', 'cancel_reason']);
        });

        DB::statement("UPDATE schedules SET approval_status = 'approved' WHERE approval_status = 'cancelled'");
        DB::statement("ALTER TABLE schedules MODIFY approval_status ENUM('pending_approval','approved','rejected') NOT NULL DEFAULT 'pending_approval'");
    }
};

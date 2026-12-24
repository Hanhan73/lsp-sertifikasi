<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            // Hanya untuk test (SQLite in-memory): MODIFY tidak dikenal SQLite.
            Schema::table('asesmens', fn (Blueprint $table) => $table->enum('status', ['registered', 'data_completed', 'payment_pending', 'pra_asesmen_started', 'scheduled', 'pre_assessment_completed', 'asesmen_started', 'assessed', 'certified', 'verified', 'paid'])->nullable()->default('registered')->change());
        } else {
            DB::statement("ALTER TABLE asesmens MODIFY COLUMN status ENUM(
                'registered',
                'data_completed',
                'payment_pending',
                'pra_asesmen_started',
                'scheduled',
                'pre_assessment_completed',
                'asesmen_started',
                'assessed',
                'certified',
                'verified',
                'paid'
            ) DEFAULT 'registered'");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            // Hanya untuk test (SQLite in-memory): MODIFY tidak dikenal SQLite.
            Schema::table('asesmens', fn (Blueprint $table) => $table->enum('status', ['registered', 'data_completed', 'pra_asesmen_started', 'scheduled', 'pre_assessment_completed', 'asesmen_started', 'assessed', 'certified', 'verified', 'paid'])->nullable()->default('registered')->change());
        } else {
            DB::statement("ALTER TABLE asesmens MODIFY COLUMN status ENUM(
                'registered',
                'data_completed',
                'pra_asesmen_started',
                'scheduled',
                'pre_assessment_completed',
                'asesmen_started',
                'assessed',
                'certified',
                'verified',
                'paid'
            ) DEFAULT 'registered'");
        }
    }
};
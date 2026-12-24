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
            Schema::table('other_receivables', fn (Blueprint $table) => $table->enum('status', ['outstanding', 'cicilan', 'lunas'])->default('outstanding')->change());
        } else {
            DB::statement("ALTER TABLE other_receivables MODIFY COLUMN status ENUM('outstanding', 'cicilan', 'lunas') NOT NULL DEFAULT 'outstanding'");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            // Hanya untuk test (SQLite in-memory): MODIFY tidak dikenal SQLite.
            Schema::table('other_receivables', fn (Blueprint $table) => $table->enum('status', ['outstanding', 'lunas'])->default('outstanding')->change());
        } else {
            DB::statement("ALTER TABLE other_receivables MODIFY COLUMN status ENUM('outstanding', 'lunas') NOT NULL DEFAULT 'outstanding'");
        }
    }
};
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tambah role 'manajer_mutu' ke enum users.role.
 * Daftar lama dicocokkan dengan production (SHOW COLUMNS, 2026-12-24).
 */
return new class extends Migration
{
    private const ROLE_LAMA = [
        'admin', 'tuk', 'asesi', 'asesor', 'bendahara',
        'super_admin', 'direktur', 'manajer_sertifikasi',
    ];

    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->enum('role', [...self::ROLE_LAMA, 'manajer_mutu'])->default('asesi')->change();
        });
    }

    public function down(): void
    {
        $jumlah = DB::table('users')->where('role', 'manajer_mutu')->count();
        if ($jumlah > 0) {
            throw new RuntimeException(
                "Rollback dibatalkan: masih ada {$jumlah} user dengan role manajer_mutu. "
                . 'Ubah atau hapus user tersebut dulu supaya datanya tidak rusak.'
            );
        }

        Schema::table('users', function (Blueprint $table) {
            $table->enum('role', self::ROLE_LAMA)->default('asesi')->change();
        });
    }
};

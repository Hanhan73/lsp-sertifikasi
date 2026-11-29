<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private array $dokumenTables = ['apl_01', 'apl_02', 'fr_ak_01'];

    public function up(): void
    {
        Schema::table('asesmens', function (Blueprint $table) {
            $table->boolean('pra_asesmen_menyusul')->default(false)->after('collective_batch_id');
        });

        foreach ($this->dokumenTables as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->boolean('diisi_oleh_lsp')->default(false);
                $table->foreignId('diisi_oleh')->nullable()->constrained('users')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        foreach ($this->dokumenTables as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->dropForeign(['diisi_oleh']);
                $table->dropColumn(['diisi_oleh_lsp', 'diisi_oleh']);
            });
        }

        Schema::table('asesmens', function (Blueprint $table) {
            $table->dropColumn('pra_asesmen_menyusul');
        });
    }
};

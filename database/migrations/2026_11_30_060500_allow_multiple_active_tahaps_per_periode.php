<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('tahap_penyusunans', function (Blueprint $table) {
            // Pastikan periode_id tetap memiliki index untuk foreign key constraint sebelum menghapus unique composite index
            $table->index('periode_id', 'tahap_penyusunans_periode_id_index');
            $table->dropUnique('unique_active_tahap_per_periode');
            $table->dropColumn('active_guard');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('tahap_penyusunans', function (Blueprint $table) {
            $table->string('active_guard', 20)
                ->virtualAs("CASE WHEN status = 'active' THEN 'active' ELSE NULL END")
                ->nullable()
                ->after('completed_by');
            $table->unique(['periode_id', 'active_guard'], 'unique_active_tahap_per_periode');
            $table->dropIndex('tahap_penyusunans_periode_id_index');
        });
    }
};

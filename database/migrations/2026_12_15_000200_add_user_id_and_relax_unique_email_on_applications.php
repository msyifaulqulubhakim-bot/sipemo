<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('penyusun_applications', function (Blueprint $table) {
            $table->foreignId('user_id')
                ->nullable()
                ->after('id')
                ->constrained('users')
                ->nullOnDelete();
            $table->index(['email', 'status', 'periode_id'], 'penyusun_app_email_status_periode_idx');
        });

        Schema::table('reviewer_applications', function (Blueprint $table) {
            $table->foreignId('user_id')
                ->nullable()
                ->after('id')
                ->constrained('users')
                ->nullOnDelete();
            $table->dropUnique('reviewer_applications_email_unique');
            $table->index('email', 'reviewer_applications_email_index');
        });
    }

    public function down(): void
    {
        Schema::table('reviewer_applications', function (Blueprint $table) {
            $table->dropIndex('reviewer_applications_email_index');
            $table->unique('email', 'reviewer_applications_email_unique');
            $table->dropForeign(['user_id']);
            $table->dropColumn('user_id');
        });

        Schema::table('penyusun_applications', function (Blueprint $table) {
            $table->dropIndex('penyusun_app_email_status_periode_idx');
            $table->dropForeign(['user_id']);
            $table->dropColumn('user_id');
        });
    }
};

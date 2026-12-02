<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'username')) {
                $table->string('username', 100)->nullable()->unique()->after('email');
            }

            if (!Schema::hasColumn('users', 'is_active')) {
                $table->boolean('is_active')->default(true)->after('is_reviewer');
            }
        });

        // Konversi penanda akun Portal lama ('kampus_api') ke 'portal' tanpa mengubah akun 'local'.
        DB::table('users')
            ->where('auth_source', 'kampus_api')
            ->update(['auth_source' => 'portal']);

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE `users` MODIFY `auth_source` ENUM('portal', 'local') NOT NULL DEFAULT 'local'");
        }

        // Tetapkan username internal awal untuk akun Admin PJJ dan LPM jika belum memiliki identitas login.
        $adminPjj = DB::table('users')
            ->where('email', 'uptpjj@uinssc.ac.id')
            ->first();

        if ($adminPjj && empty($adminPjj->username) && !DB::table('users')->where('username', 'admin_pjj')->exists()) {
            DB::table('users')
                ->where('id', $adminPjj->id)
                ->update([
                    'username' => 'admin_pjj',
                    'auth_source' => 'local',
                ]);
        }

        $lpmUser = DB::table('users')
            ->where('email', 'lpm@uinssc.ac.id')
            ->first();

        if ($lpmUser && empty($lpmUser->username) && !DB::table('users')->where('username', 'lpm')->exists()) {
            DB::table('users')
                ->where('id', $lpmUser->id)
                ->update([
                    'username' => 'lpm',
                    'auth_source' => 'local',
                ]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE `users` MODIFY `auth_source` VARCHAR(30) NOT NULL DEFAULT 'local'");
        }

        DB::table('users')
            ->where('auth_source', 'portal')
            ->update(['auth_source' => 'kampus_api']);

        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'is_active')) {
                $table->dropColumn('is_active');
            }

            if (Schema::hasColumn('users', 'username')) {
                $table->dropUnique(['username']);
                $table->dropColumn('username');
            }
        });
    }
};

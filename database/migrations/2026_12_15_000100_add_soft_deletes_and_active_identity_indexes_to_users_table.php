<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $driver = DB::getDriverName();

        Schema::table('users', function (Blueprint $table) {
            $table->softDeletes();
            $table->dropUnique('users_email_unique');
            $table->dropUnique('users_username_unique');
            $table->index('email', 'users_email_index');
            $table->index('username', 'users_username_index');
        });

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            DB::statement(
                'ALTER TABLE `users` '
                . 'ADD COLUMN `active_email` VARCHAR(255) GENERATED ALWAYS AS (IF(`deleted_at` IS NULL, `email`, NULL)) VIRTUAL, '
                . 'ADD UNIQUE INDEX `users_active_email_unique` (`active_email`), '
                . 'ADD COLUMN `active_username` VARCHAR(100) GENERATED ALWAYS AS (IF(`deleted_at` IS NULL, `username`, NULL)) VIRTUAL, '
                . 'ADD UNIQUE INDEX `users_active_username_unique` (`active_username`)'
            );
        } elseif ($driver === 'sqlite') {
            DB::statement('CREATE UNIQUE INDEX users_active_email_unique ON users (email) WHERE deleted_at IS NULL');
            DB::statement('CREATE UNIQUE INDEX users_active_username_unique ON users (username) WHERE deleted_at IS NULL');
        }
    }

    public function down(): void
    {
        $driver = DB::getDriverName();

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            DB::statement(
                'ALTER TABLE `users` '
                . 'DROP INDEX `users_active_email_unique`, '
                . 'DROP COLUMN `active_email`, '
                . 'DROP INDEX `users_active_username_unique`, '
                . 'DROP COLUMN `active_username`'
            );
        } elseif ($driver === 'sqlite') {
            DB::statement('DROP INDEX IF EXISTS users_active_email_unique');
            DB::statement('DROP INDEX IF EXISTS users_active_username_unique');
        }

        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex('users_email_index');
            $table->dropIndex('users_username_index');
            $table->unique('email', 'users_email_unique');
            $table->unique('username', 'users_username_unique');
            $table->dropSoftDeletes();
        });
    }
};

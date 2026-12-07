<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Only run on PostgreSQL - SQLite tests use separate migrations
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        // Target account_origin values (including 'google')
        $origins = [
            'local_simulation',
            'sso_pnj',
            'google',
        ];

        // PostgreSQL: drop existing check constraint and add new one
        DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_account_origin_check');

        $originList = implode("', '", $origins);
        DB::statement("ALTER TABLE users ADD CONSTRAINT users_account_origin_check CHECK (account_origin IN ('{$originList}'))");

        // Ensure default is 'local_simulation'
        DB::statement("ALTER TABLE users ALTER COLUMN account_origin SET DEFAULT 'local_simulation'");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Only run on PostgreSQL
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_account_origin_check');
        // Restore original 2 values (without google)
        DB::statement("ALTER TABLE users ADD CONSTRAINT users_account_origin_check CHECK (account_origin IN ('local_simulation', 'sso_pnj'))");
        DB::statement("ALTER TABLE users ALTER COLUMN account_origin SET DEFAULT 'local_simulation'");
    }
};

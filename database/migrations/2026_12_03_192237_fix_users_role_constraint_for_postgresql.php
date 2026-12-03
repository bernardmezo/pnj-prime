<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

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

        // Target roles from Role enum (8 roles)
        $roles = [
            'customer',
            'admin_rtpu',
            'admin_p3m',
            'admin_pengelola',
            'admin_jurusan',
            'pimpinan_rtpu',
            'direktur',
            'super_admin',
        ];

        // PostgreSQL: drop existing check constraint and add new one
        DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_role_check');

        $roleList = implode("', '", $roles);
        DB::statement("ALTER TABLE users ADD CONSTRAINT users_role_check CHECK (role IN ('{$roleList}'))");

        // Ensure default is 'customer'
        DB::statement("ALTER TABLE users ALTER COLUMN role SET DEFAULT 'customer'");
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

        DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_role_check');
        // Restore original 4 roles
        DB::statement("ALTER TABLE users ADD CONSTRAINT users_role_check CHECK (role IN ('admin_rtpu', 'dosen_peneliti', 'mahasiswa', 'eksternal'))");
        DB::statement("ALTER TABLE users ALTER COLUMN role SET DEFAULT 'eksternal'");
    }
};

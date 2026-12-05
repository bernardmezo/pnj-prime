<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public $withinTransaction = false;

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $driver = DB::getDriverName();
        $final = ['customer', 'admin_rtpu', 'admin_p3m', 'admin_pengelola', 'admin_jurusan', 'pimpinan_rtpu', 'direktur', 'super_admin'];

        if ($driver === 'sqlite') {
            // Rebuild users table with expanded enum including admin_jurusan
            $this->rebuildUsersTableForSqlite($final);
        }
    }

    public function down(): void
    {
        // no-op
    }

    protected function rebuildUsersTableForSqlite(array $roles): void
    {
        $schema = DB::selectOne("SELECT sql FROM sqlite_master WHERE type = 'table' AND name = 'users'")->sql;
        $pattern = '/check\s*\(\s*["`\[]?role["`\]]?\s+in\s*\([^)]*\)\s*\)/i';
        $allowed = implode(', ', array_map(fn ($role) => "'".str_replace("'", "''", $role)."'", $roles));
        $schema = preg_replace($pattern, 'check ("role" in ('.$allowed.'))', $schema, 1, $count);
        if ($count !== 1) {
            throw new RuntimeException('Cannot safely locate the SQLite users role check constraint.');
        }

        $objects = DB::select("SELECT sql FROM sqlite_master WHERE tbl_name = 'users' AND type IN ('index', 'trigger') AND sql IS NOT NULL");
        $columns = array_column(array_filter(DB::select('PRAGMA table_xinfo("users")'), fn ($column) => $column->hidden === 0), 'name');
        $columnList = implode(', ', array_map(fn ($column) => '"'.str_replace('"', '""', $column).'"', $columns));
        $schema = preg_replace('/^CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?(?:"users"|`users`|\[users\]|users)/i', 'CREATE TABLE "users_new"', $schema, 1, $count);
        if ($count !== 1) {
            throw new RuntimeException('Cannot safely rewrite the SQLite users table definition.');
        }

        $foreignKeys = (int) DB::scalar('PRAGMA foreign_keys');
        if ($foreignKeys) {
            Schema::disableForeignKeyConstraints();
            if ((int) DB::scalar('PRAGMA foreign_keys')) {
                throw new RuntimeException('Cannot rebuild users while SQLite foreign keys are enabled in a transaction.');
            }
        }

        try {
            DB::transaction(function () use ($schema, $columnList, $objects) {
                DB::statement($schema);
                DB::statement("INSERT INTO users_new ({$columnList}) SELECT {$columnList} FROM users");
                DB::statement('DROP TABLE users');
                DB::statement('ALTER TABLE users_new RENAME TO users');
                foreach ($objects as $object) {
                    DB::statement($object->sql);
                }
            });
        } finally {
            if ($foreignKeys) {
                Schema::enableForeignKeyConstraints();
            }
        }
    }
};

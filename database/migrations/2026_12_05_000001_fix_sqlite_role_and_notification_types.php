<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            return;
        }

        $db = DB::connection();
        if ($db->transactionLevel() !== 0 || $db->getPdo()->inTransaction()) {
            throw new RuntimeException('SQLite rebuild requires no surrounding transaction.');
        }
        // SQLite reparses all views during ALTER TABLE; even unrelated or nested
        // views can make a drop-and-rename rebuild unsafe. Refuse all views rather
        // than attempting unreliable SQL dependency parsing.
        if ($db->scalar("SELECT count(*) FROM sqlite_master WHERE type = 'view'")
            || $db->scalar("SELECT count(*) FROM sqlite_temp_master WHERE type = 'view'")) {
            throw new RuntimeException('SQLite views prevent safe rebuild; remove them before migrating.');
        }
        $foreignKeys = (int) $db->scalar('PRAGMA foreign_keys');
        try {
            $db->statement('PRAGMA foreign_keys = OFF');
            if ((int) $db->scalar('PRAGMA foreign_keys') !== 0) {
                throw new RuntimeException('Unable to disable foreign keys for SQLite rebuild.');
            }
            $db->transaction(function () use ($db) {
                if ($db->select('PRAGMA foreign_key_check')) {
                    throw new RuntimeException('Existing foreign key violations prevent SQLite rebuild.');
                }
                $this->rebuild('users');
                $this->rebuild('notifications');
                if ($db->select('PRAGMA foreign_key_check')) {
                    throw new RuntimeException('Foreign key violations after SQLite rebuild.');
                }
            });
        } finally {
            $db->statement('PRAGMA foreign_keys = '.($foreignKeys ? 'ON' : 'OFF'));
        }
    }

    private function rebuild(string $table): void
    {
        $db = DB::connection();
        $sql = $db->scalar("SELECT sql FROM sqlite_master WHERE type = 'table' AND name = ?", [$table]);
        if (! is_string($sql)) {
            throw new RuntimeException("Missing table {$table}.");
        }
        $columns = $db->select('PRAGMA table_xinfo("'.$table.'")');
        foreach ($columns as $column) {
            if ((int) $column->hidden !== 0) {
                throw new RuntimeException("Unsupported generated or hidden column in {$table}.");
            }
        }
        if ($table === 'users') {
            $pattern = '/CHECK\s*\(\s*["`\[]?role["`\]]?\s+IN\s*\(\s*\'[^\']*\'(?:\s*,\s*\'[^\']*\')*\s*\)\s*\)/i';
            $replacement = "CHECK (role IN ('customer', 'admin_rtpu', 'admin_p3m', 'admin_pengelola', 'admin_jurusan', 'pimpinan_rtpu', 'direktur', 'super_admin'))";
            $updated = preg_replace($pattern, $replacement, $sql, -1, $count);
            if ($count !== 1) {
                throw new RuntimeException('Unsupported users role constraint; refusing rebuild.');
            }

            // Also fix account_origin constraint to include 'google'
            $pattern2 = '/CHECK\s*\(\s*["`\[]?account_origin["`\]]?\s+IN\s*\(\s*\'[^\']*\'(?:\s*,\s*\'[^\']*\')*\s*\)\s*\)/i';
            $replacement2 = "CHECK (account_origin IN ('local_simulation', 'sso_pnj', 'google'))";
            $updated = preg_replace($pattern2, $replacement2, $updated, -1, $count2);
            if ($count2 !== 1) {
                throw new RuntimeException('Unsupported users account_origin constraint; refusing rebuild.');
            }
        } else {
            // Preserve the known UUID-compatible definitions, including Laravel's
            // VARCHAR NOT NULL column with a separate single-column primary key.
            $ids = array_values(array_filter($columns, fn ($column) => $column->name === 'id'));
            $primary = array_values(array_filter($columns, fn ($column) => (int) $column->pk !== 0));
            // Laravel's UUID-compatible layout: "id" varchar not null + table-level primary key ("id").
            if (count($ids) === 1 && count($primary) === 1 && (int) $ids[0]->pk === 1
                && (int) $ids[0]->notnull === 1 && strtoupper($ids[0]->type) === 'VARCHAR'
                && preg_match('/,\s*primary\s+key\s*\(\s*["`\[]?id["`\]]?\s*\)\s*\)\s*$/i', $sql) === 1
                && stripos($sql, 'AUTOINCREMENT') === false) {
                return;
            }
            if (count($ids) === 1 && count($primary) === 1 && (int) $ids[0]->pk === 1
                && (int) $ids[0]->notnull === 1 && strtoupper($ids[0]->type) === 'TEXT'
                && preg_match('/(?:\(|,)\s*["`\[]?id["`\]]?\s+TEXT\s+NOT\s+NULL\s+PRIMARY\s+KEY\s*(?=,|\))/i', $sql) === 1) {
                return;
            }
            $pattern = '/(["`\[]?id["`\]]?\s+)INTEGER\s+PRIMARY\s+KEY(?:\s+AUTOINCREMENT)?/i';
            $updated = preg_replace($pattern, '$1TEXT NOT NULL PRIMARY KEY', $sql, -1, $count);
            if ($count !== 1) {
                throw new RuntimeException('Unsupported notifications id definition; refusing rebuild.');
            }
        }
        $temporary = '__migration_rebuild_'.$table;
        if ($db->scalar('SELECT count(*) FROM sqlite_master WHERE name = ?', [$temporary])) {
            throw new RuntimeException("Temporary table {$temporary} already exists.");
        }
        $objects = $db->select("SELECT sql FROM sqlite_master WHERE tbl_name = ? AND type IN ('index', 'trigger') AND sql IS NOT NULL ORDER BY type, name", [$table]);
        $quoted = preg_quote($table, '/');
        $create = preg_replace('/^CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?(?:"'.$quoted.'"|`'.$quoted.'`|\['.$quoted.'\]|'.$quoted.')(?=\s*\()/i', 'CREATE TABLE "'.$temporary.'"', $updated, 1, $count);
        if ($count !== 1) {
            throw new RuntimeException("Unsupported CREATE TABLE syntax for {$table}.");
        }
        $names = array_map(fn ($column) => '"'.str_replace('"', '""', $column->name).'"', $columns);
        $list = implode(', ', $names);
        $db->statement($create);
        $db->statement('INSERT INTO "'.$temporary.'" ('.$list.') SELECT '.$list.' FROM "'.$table.'"');
        $db->statement('DROP TABLE "'.$table.'"');
        $db->statement('ALTER TABLE "'.$temporary.'" RENAME TO "'.$table.'"');
        foreach ($objects as $object) {
            $db->statement($object->sql);
        }
    }

    public function down(): void
    {
        // Converting UUIDs or newer roles back would lose data.
    }
};

<?php

namespace Tests\Unit;

use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Events\Dispatcher;
use Illuminate\Container\Container;
use Illuminate\Support\Facades\Facade;
use PHPUnit\Framework\TestCase;

class SqliteUsersRebuildMigrationTest extends TestCase
{
    public function test_rebuild_preserves_existing_columns_and_values(): void
    {
        $container = new Container;
        Facade::clearResolvedInstances();
        $capsule = new Capsule($container);
        $capsule->addConnection(['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
        $capsule->setEventDispatcher(new Dispatcher($container));
        $capsule->setAsGlobal();
        $container->instance('db', $capsule->getDatabaseManager());
        $container->bind('db.schema', fn () => $capsule->getConnection()->getSchemaBuilder());
        Facade::setFacadeApplication($container);

        try {
            $db = $capsule->getConnection();
            $db->statement('PRAGMA foreign_keys = ON');
            $db->statement("CREATE TABLE users (id INTEGER PRIMARY KEY, name VARCHAR NOT NULL, email VARCHAR NOT NULL UNIQUE, password VARCHAR NOT NULL, role VARCHAR NOT NULL DEFAULT 'customer' CHECK (role IN ('customer', 'admin_rtpu')), pdp_consent_at DATETIME, pdp_consent_version VARCHAR(20), extra_data TEXT)");
            $db->insert('INSERT INTO users (id, name, email, password, role, pdp_consent_at, pdp_consent_version, extra_data) VALUES (?, ?, ?, ?, ?, ?, ?, ?)', [1, 'Test', 'test@example.test', 'hash', 'customer', '2026-10-15 10:00:00', 'v1', 'keep me']);
            $db->statement('CREATE TABLE child (id INTEGER PRIMARY KEY, user_id INTEGER REFERENCES users(id) ON DELETE CASCADE)');
            $db->statement('INSERT INTO child VALUES (1, 1)');
            $db->statement('CREATE INDEX users_extra_idx ON users(extra_data)');

            $migration = require __DIR__.'/../../database/draft_schema/2026_11_09_090615_rebuild_users_table_for_sqlite_admin_jurusan.php';
            $migration->up();

            $columns = $db->getSchemaBuilder()->getColumnListing('users');
            $this->assertContains('pdp_consent_at', $columns);
            $this->assertContains('pdp_consent_version', $columns);
            $this->assertContains('extra_data', $columns);
            $user = (array) $db->table('users')->where('id', 1)->first();
            $this->assertSame('2026-10-15 10:00:00', $user['pdp_consent_at']);
            $this->assertSame('v1', $user['pdp_consent_version']);
            $this->assertSame('keep me', $user['extra_data']);
            $this->assertSame(1, $db->table('child')->count());
            $this->assertSame(1, (int) $db->scalar('PRAGMA foreign_keys'));
            $this->assertNotNull($db->selectOne("SELECT name FROM sqlite_master WHERE type = 'index' AND name = 'users_extra_idx'"));
            $db->table('users')->insert(['name' => 'Admin', 'email' => 'admin@example.test', 'password' => 'hash', 'role' => 'admin_jurusan']);
            $this->assertSame('admin_jurusan', $db->table('users')->where('email', 'admin@example.test')->value('role'));
        } finally {
            Facade::clearResolvedInstances();
            Facade::setFacadeApplication(null);
            $capsule->getDatabaseManager()->disconnect();
        }
    }
}

<?php

namespace Tests\Unit;

use Illuminate\Container\Container;
use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\QueryException;
use Illuminate\Events\Dispatcher;
use Illuminate\Support\Facades\Facade;
use PHPUnit\Framework\TestCase;

class SqliteRoleNotificationMigrationAuditTest extends TestCase
{
    public function test_opsi_source_constraint_accepts_application_values_and_rejects_unknown(): void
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
            $migration = require __DIR__.'/../../database/migrations/2026_10_12_000001_create_opsi_table.php';
            $migration->up();
            foreach (['admin', 'usulan_p3m', 'pengelola'] as $i => $source) {
                $db->table('opsi')->insert(['opsi_type' => 'Product', 'opsi_id' => $i + 1, 'jenis' => 'addon', 'nama' => 'Option', 'sumber' => $source]);
            }
            $this->assertSame(3, $db->table('opsi')->count());
            try {
                $db->table('opsi')->insert(['opsi_type' => 'Product', 'opsi_id' => 4, 'jenis' => 'addon', 'nama' => 'Option', 'sumber' => 'unknown']);
                $this->fail('Unknown source must be rejected');
            } catch (QueryException $e) {
                $this->assertStringContainsString('CHECK constraint failed', $e->getMessage());
            }
            $this->assertSame(3, $db->table('opsi')->count());
        } finally {
            Facade::clearResolvedInstances();
            Facade::setFacadeApplication(null);
            $capsule->getDatabaseManager()->disconnect();
        }
    }

    public function test_file_database_with_views_fails_closed_without_changing_anything(): void
    {
        foreach (['users', 'notifications'] as $target) {
            $file = tempnam(sys_get_temp_dir(), 'migration-view-');
            $container = new Container;
            Facade::clearResolvedInstances();
            $capsule = new Capsule($container);
            $capsule->addConnection(['driver' => 'sqlite', 'database' => $file, 'prefix' => '']);
            $capsule->setEventDispatcher(new Dispatcher($container));
            $capsule->setAsGlobal();
            $container->instance('db', $capsule->getDatabaseManager());
            Facade::setFacadeApplication($container);
            try {
                $db = $capsule->getConnection();
                $db->statement('PRAGMA foreign_keys = ON');
                $db->statement("CREATE TABLE users (id INTEGER PRIMARY KEY, role TEXT NOT NULL CHECK (role IN ('customer')), email TEXT UNIQUE)");
                $db->statement('CREATE TABLE notifications (id INTEGER PRIMARY KEY AUTOINCREMENT, data TEXT NOT NULL)');
                $db->statement('CREATE TABLE child (id INTEGER PRIMARY KEY, user_id INTEGER REFERENCES users(id))');
                $db->statement('CREATE TABLE log (message TEXT)');
                $db->statement('CREATE INDEX users_email_idx ON users(email)');
                $db->statement("CREATE TRIGGER notifications_log AFTER UPDATE ON notifications BEGIN INSERT INTO log VALUES ('updated'); END");
                $db->statement("INSERT INTO users VALUES (1, 'customer', 'one@example.test')");
                $db->statement("INSERT INTO notifications VALUES (42, 'keep')");
                $db->statement('INSERT INTO child VALUES (1, 1)');
                $db->statement('CREATE VIEW dependent_view AS SELECT * FROM "'.$target.'"');
                $before = $db->select('SELECT type, name, tbl_name, sql FROM sqlite_master ORDER BY type, name');
                $migration = require __DIR__.'/../../database/migrations/2026_12_05_000001_fix_sqlite_role_and_notification_types.php';
                try {
                    $migration->up();
                    $this->fail('Views must be rejected before any rebuild');
                } catch (\RuntimeException $e) {
                    $this->assertStringContainsString('views', strtolower($e->getMessage()));
                }
                $this->assertEquals($before, $db->select('SELECT type, name, tbl_name, sql FROM sqlite_master ORDER BY type, name'));
                $this->assertSame('customer', $db->table('users')->value('role'));
                $this->assertSame('keep', $db->table('notifications')->value('data'));
                $this->assertCount(1, $db->select('SELECT * FROM dependent_view'));
                $this->assertSame([], $db->select('PRAGMA foreign_key_check'));
                $this->assertSame(1, (int) $db->scalar('PRAGMA foreign_keys'));
            } finally {
                Facade::clearResolvedInstances();
                Facade::setFacadeApplication(null);
                $capsule->getDatabaseManager()->disconnect();
                unlink($file);
            }
        }
    }

    public function test_invalid_foreign_keys_roll_back_both_rebuilds(): void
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
            $db->statement("CREATE TABLE users (id INTEGER PRIMARY KEY, role TEXT CHECK (role IN ('customer'))) ");
            $db->statement("INSERT INTO users VALUES (1,'customer')");
            $db->statement('CREATE TABLE notifications (id INTEGER PRIMARY KEY AUTOINCREMENT, data TEXT)');
            $db->statement("INSERT INTO notifications VALUES (42,'keep')");
            $db->statement('CREATE TABLE child (id INTEGER PRIMARY KEY, user_id INTEGER REFERENCES users(id))');
            $db->statement('INSERT INTO child VALUES (1,999)');
            $db->statement('PRAGMA foreign_keys = ON');
            $before = $db->select('SELECT type, name, tbl_name, sql FROM sqlite_master WHERE sql IS NOT NULL ORDER BY name');
            $migration = require __DIR__.'/../../database/migrations/2026_12_05_000001_fix_sqlite_role_and_notification_types.php';
            try {
                $migration->up();
                $this->fail('Invalid foreign keys must abort migration');
            } catch (\RuntimeException $e) {
                $this->assertStringContainsString('foreign key', strtolower($e->getMessage()));
            }
            $this->assertEquals($before, $db->select('SELECT type, name, tbl_name, sql FROM sqlite_master WHERE sql IS NOT NULL ORDER BY name'));
            $this->assertSame('keep', $db->table('notifications')->where('id', 42)->value('data'));
            $this->assertSame('customer', $db->table('users')->where('id', 1)->value('role'));
            $this->assertSame(1, (int) $db->scalar('PRAGMA foreign_keys'));
        } finally {
            Facade::clearResolvedInstances();
            Facade::setFacadeApplication(null);
            $capsule->getDatabaseManager()->disconnect();
        }
    }

    public function test_unsupported_notification_schema_rolls_back_users_rebuild(): void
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
            $db->statement("CREATE TABLE users (id INTEGER PRIMARY KEY, role TEXT CHECK (role IN ('customer')))");
            $db->statement("INSERT INTO users VALUES (1, 'customer')");
            // No id column: the second rebuild must fail without committing the first.
            $db->statement('CREATE TABLE notifications (payload TEXT NOT NULL)');
            $db->statement("INSERT INTO notifications VALUES ('keep')");
            $before = $db->select('SELECT type, name, tbl_name, sql FROM sqlite_master WHERE sql IS NOT NULL ORDER BY name');
            $migration = require __DIR__.'/../../database/migrations/2026_12_05_000001_fix_sqlite_role_and_notification_types.php';
            try {
                $migration->up();
                $this->fail('Unsupported schema must abort migration');
            } catch (\Exception $e) {
                $this->assertNotEmpty($e->getMessage());
            }
            $this->assertEquals($before, $db->select('SELECT type, name, tbl_name, sql FROM sqlite_master WHERE sql IS NOT NULL ORDER BY name'));
            $this->assertSame('customer', $db->table('users')->where('id', 1)->value('role'));
            $this->assertSame('keep', $db->table('notifications')->value('payload'));
            $this->assertSame(1, (int) $db->scalar('PRAGMA foreign_keys'));
        } finally {
            Facade::clearResolvedInstances();
            Facade::setFacadeApplication(null);
            $capsule->getDatabaseManager()->disconnect();
        }
    }

    public function test_populated_schema_is_preserved_on_success(): void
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
            $db->statement("CREATE TABLE users (id INTEGER PRIMARY KEY, role TEXT NOT NULL DEFAULT 'customer' CHECK (role IN ('customer','admin_rtpu')), email TEXT NOT NULL UNIQUE, extra TEXT NOT NULL CHECK (length(extra)>0), account_origin TEXT NOT NULL DEFAULT 'local_simulation' CHECK (account_origin IN ('local_simulation', 'sso_pnj')))");
            $db->statement("CREATE INDEX users_extra_idx ON users(extra) WHERE extra <> ''");
            $db->statement('CREATE TABLE child (id INTEGER PRIMARY KEY, user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE)');
            $db->statement('CREATE TABLE log (message TEXT)');
            $db->statement("CREATE TRIGGER users_update_log AFTER UPDATE ON users BEGIN INSERT INTO log VALUES ('updated'); END");
            $db->statement("INSERT INTO users (id, role, email, extra) VALUES (1, 'customer', 'one@example.test', 'keep')");
            $db->statement('INSERT INTO child VALUES (1,1)');
            $db->statement('CREATE TABLE notifications (id INTEGER PRIMARY KEY AUTOINCREMENT, type TEXT NOT NULL, notifiable_type TEXT NOT NULL, notifiable_id INTEGER NOT NULL, data TEXT NOT NULL, read_at TEXT, created_at TEXT, updated_at TEXT)');
            $db->statement('CREATE INDEX notifications_owner_idx ON notifications(notifiable_type, notifiable_id)');
            $db->statement("CREATE TRIGGER notifications_update_log AFTER UPDATE ON notifications BEGIN INSERT INTO log VALUES ('notification'); END");
            $db->statement("INSERT INTO notifications (id,type,notifiable_type,notifiable_id,data) VALUES (42,'existing','User',1,'keep')");
            $migration = require __DIR__.'/../../database/migrations/2026_12_05_000001_fix_sqlite_role_and_notification_types.php';
            $migration->up();

            foreach (['users_extra_idx', 'users_update_log', 'notifications_owner_idx', 'notifications_update_log'] as $name) {
                $this->assertNotNull($db->selectOne('SELECT name FROM sqlite_master WHERE name = ?', [$name]), "lost {$name}");
            }
            $this->assertStringContainsString('length(extra)>0', $db->scalar("SELECT sql FROM sqlite_master WHERE name='users'"));
            $db->insert("INSERT INTO users (id,role,email,extra) VALUES (2,'admin_jurusan','two@example.test','new')");
            $db->insert("INSERT INTO notifications (id,type,notifiable_type,notifiable_id,data) VALUES ('4e279a17-0290-4d9c-846e-fd2ff435b88c','new','User',1,'new')");

            try {
                $db->statement("INSERT INTO notifications (id,type,notifiable_type,notifiable_id,data) VALUES (NULL,'invalid','User',1,'invalid')");
                $this->fail('Notification IDs must reject NULL');
            } catch (QueryException $e) {
                $this->assertStringContainsString('NOT NULL constraint failed', $e->getMessage());
            }
            $this->assertSame(2, $db->table('notifications')->count());
            $this->assertSame('keep', $db->table('users')->where('id', 1)->value('extra'));
            $this->assertSame('keep', $db->table('notifications')->where('id', 42)->value('data'));
            $this->assertSame(1, $db->table('child')->count());
            $this->assertSame([], $db->select('PRAGMA foreign_key_check'));
            $beforeRollback = $db->select('SELECT type, name, tbl_name, sql FROM sqlite_master WHERE sql IS NOT NULL ORDER BY name');
            $migration->down();
            $this->assertEquals($beforeRollback, $db->select('SELECT type, name, tbl_name, sql FROM sqlite_master WHERE sql IS NOT NULL ORDER BY name'));
            $this->assertSame(2, $db->table('notifications')->count());
            $this->assertSame('keep', $db->table('notifications')->where('id', 42)->value('data'));
            $this->assertSame(1, (int) $db->scalar('PRAGMA foreign_keys'));
        } finally {
            Facade::clearResolvedInstances();
            Facade::setFacadeApplication(null);
            $capsule->getDatabaseManager()->disconnect();
        }
    }

    public function test_existing_varchar_table_primary_key_is_preserved_without_rebuild(): void
    {
        $container = new Container;
        Facade::clearResolvedInstances();
        $capsule = new Capsule($container);
        $capsule->addConnection(['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
        $capsule->setAsGlobal();
        $container->instance('db', $capsule->getDatabaseManager());
        Facade::setFacadeApplication($container);
        try {
            $db = $capsule->getConnection();
            $db->statement('PRAGMA foreign_keys = ON');
            $db->statement("CREATE TABLE users (id INTEGER PRIMARY KEY, role TEXT CHECK (role IN ('customer')), account_origin TEXT NOT NULL DEFAULT 'local_simulation' CHECK (account_origin IN ('local_simulation', 'sso_pnj')))");
            $db->statement("INSERT INTO users (id, role) VALUES (1, 'customer')");
            $db->statement('CREATE TABLE "notifications" ("id" varchar not null, "type" varchar not null, "notifiable_type" varchar not null, "notifiable_id" integer not null, "data" text not null, "read_at" datetime, "created_at" datetime, "updated_at" datetime, primary key ("id"))');
            $db->statement('CREATE INDEX notification_owner ON notifications(notifiable_type, notifiable_id)');
            $db->statement("INSERT INTO notifications (id,type,notifiable_type,notifiable_id,data) VALUES ('4e279a17-0290-4d9c-846e-fd2ff435b88c','test','User',1,'keep')");
            $before = $db->select("SELECT type, name, sql, rootpage FROM sqlite_master WHERE tbl_name='notifications' ORDER BY name");
            $migration = require __DIR__.'/../../database/migrations/2026_12_05_000001_fix_sqlite_role_and_notification_types.php';
            $migration->up();
            $this->assertEquals($before, $db->select("SELECT type, name, sql, rootpage FROM sqlite_master WHERE tbl_name='notifications' ORDER BY name"));
            $this->assertSame('keep', $db->table('notifications')->value('data'));
            $db->statement("INSERT INTO users (id, role) VALUES (2, 'admin_jurusan')");
            $migration->down();
            $this->assertSame(2, $db->table('users')->count());
            $this->assertSame([], $db->select('PRAGMA foreign_key_check'));
            $this->assertSame(1, (int) $db->scalar('PRAGMA foreign_keys'));
        } finally {
            Facade::clearResolvedInstances();
            Facade::setFacadeApplication(null);
            $capsule->getDatabaseManager()->disconnect();
        }
    }

    public function test_unsafe_varchar_notification_keys_fail_closed_and_roll_back(): void
    {
        foreach ([
            'id VARCHAR, PRIMARY KEY (id)',
            'id VARCHAR NOT NULL, other TEXT NOT NULL, PRIMARY KEY (id, other)',
            'id BLOB NOT NULL, PRIMARY KEY (id)',
        ] as $definition) {
            $container = new Container;
            Facade::clearResolvedInstances();
            $capsule = new Capsule($container);
            $capsule->addConnection(['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
            $capsule->setAsGlobal();
            $container->instance('db', $capsule->getDatabaseManager());
            Facade::setFacadeApplication($container);
            try {
                $db = $capsule->getConnection();
                $db->statement('PRAGMA foreign_keys = ON');
                $db->statement("CREATE TABLE users (id INTEGER PRIMARY KEY, role TEXT CHECK (role IN ('customer')), account_origin TEXT NOT NULL DEFAULT 'local_simulation' CHECK (account_origin IN ('local_simulation', 'sso_pnj')))");
                $db->statement("INSERT INTO users (id, role) VALUES (1, 'customer')");
                $db->statement('CREATE TABLE notifications ('.$definition.')');
                $before = $db->select('SELECT type, name, tbl_name, sql FROM sqlite_master WHERE sql IS NOT NULL ORDER BY name');
                $migration = require __DIR__.'/../../database/migrations/2026_12_05_000001_fix_sqlite_role_and_notification_types.php';
                try {
                    $migration->up();
                    $this->fail('Unsafe notification definition accepted: '.$definition);
                } catch (\RuntimeException $e) {
                    $this->assertStringContainsString('Unsupported notifications id definition', $e->getMessage());
                }
                $this->assertEquals($before, $db->select('SELECT type, name, tbl_name, sql FROM sqlite_master WHERE sql IS NOT NULL ORDER BY name'));
                $this->assertSame('customer', $db->table('users')->value('role'));
                $this->assertSame(1, (int) $db->scalar('PRAGMA foreign_keys'));
            } finally {
                Facade::clearResolvedInstances();
                Facade::setFacadeApplication(null);
                $capsule->getDatabaseManager()->disconnect();
            }
        }
    }

    public function test_reapply_on_already_upgraded_schema_is_idempotent(): void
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
            $db->statement("CREATE TABLE users (id INTEGER PRIMARY KEY, role TEXT NOT NULL CHECK (role IN ('customer','admin_rtpu')), account_origin TEXT NOT NULL DEFAULT 'local_simulation' CHECK (account_origin IN ('local_simulation', 'sso_pnj')))");
            $db->statement("INSERT INTO users (id, role) VALUES (1,'customer')");
            $db->statement('CREATE TABLE notifications (id INTEGER PRIMARY KEY AUTOINCREMENT, type TEXT NOT NULL, notifiable_type TEXT NOT NULL, notifiable_id INTEGER NOT NULL, data TEXT NOT NULL, read_at TEXT, created_at TEXT, updated_at TEXT)');
            $db->statement("INSERT INTO notifications (id,type,notifiable_type,notifiable_id,data) VALUES (42,'existing','User',1,'keep')");
            $path = __DIR__.'/../../database/migrations/2026_12_05_000001_fix_sqlite_role_and_notification_types.php';
            (require $path)->up();
            $upgraded = $db->select('SELECT type, name, tbl_name, sql FROM sqlite_master WHERE sql IS NOT NULL ORDER BY name');
            // Simulate rollback (no-op down) + ledger removal, then reapply with a fresh instance.
            (require $path)->down();
            (require $path)->up();
            $this->assertEquals($upgraded, $db->select('SELECT type, name, tbl_name, sql FROM sqlite_master WHERE sql IS NOT NULL ORDER BY name'));
            $this->assertSame('keep', $db->table('notifications')->where('id', 42)->value('data'));
            $this->assertSame('customer', $db->table('users')->where('id', 1)->value('role'));
            $this->assertSame([], $db->select('PRAGMA foreign_key_check'));
            $this->assertSame(1, (int) $db->scalar('PRAGMA foreign_keys'));
        } finally {
            Facade::clearResolvedInstances();
            Facade::setFacadeApplication(null);
            $capsule->getDatabaseManager()->disconnect();
        }
    }
}

<?php

namespace Tests\Unit;

use Illuminate\Container\Container;
use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Support\Facades\Facade;
use PHPUnit\Framework\TestCase;

class PdpConsentAdditiveMigrationTest extends TestCase
{
    public function test_existing_consent_values_survive_partial_and_complete_schemas_and_rollback(): void
    {
        foreach (['at', 'version', 'both'] as $existing) {
            $container = new Container;
            $capsule = new Capsule($container);
            $capsule->addConnection(['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
            $container->instance('db', $capsule->getDatabaseManager());
            $container->bind('db.schema', fn () => $capsule->getConnection()->getSchemaBuilder());
            Facade::setFacadeApplication($container);

            try {
                $db = $capsule->getConnection();
                $db->statement('CREATE TABLE users (id INTEGER PRIMARY KEY)');
                if ($existing !== 'version') {
                    $db->statement('ALTER TABLE users ADD COLUMN pdp_consent_at DATETIME');
                }
                if ($existing !== 'at') {
                    $db->statement('ALTER TABLE users ADD COLUMN pdp_consent_version VARCHAR(20)');
                }
                $values = ['id' => 1];
                if ($existing !== 'version') {
                    $values['pdp_consent_at'] = '2026-10-15 10:00:00';
                }
                if ($existing !== 'at') {
                    $values['pdp_consent_version'] = 'v1';
                }
                $db->table('users')->insert($values);
                $migration = require __DIR__.'/../../database/migrations/2026_11_25_000002_restore_pdp_consent_columns_to_users_table.php';
                $migration->up();
                $migration->up();
                $migration->down();
                $row = (array) $db->table('users')->first();
                $this->assertSame($values['pdp_consent_at'] ?? null, $row['pdp_consent_at']);
                $this->assertSame($values['pdp_consent_version'] ?? null, $row['pdp_consent_version']);
            } finally {
                Facade::clearResolvedInstances();
                Facade::setFacadeApplication(null);
                $capsule->getDatabaseManager()->disconnect();
            }
        }
    }

    public function test_missing_columns_are_added_as_nullable_without_backfill(): void
    {
        $container = new Container;
        $capsule = new Capsule($container);
        $capsule->addConnection(['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
        $container->instance('db', $capsule->getDatabaseManager());
        $container->bind('db.schema', fn () => $capsule->getConnection()->getSchemaBuilder());
        Facade::setFacadeApplication($container);

        try {
            $db = $capsule->getConnection();
            $db->statement('CREATE TABLE users (id INTEGER PRIMARY KEY)');
            $db->statement('INSERT INTO users (id) VALUES (1)');
            $path = __DIR__.'/../../database/migrations/2026_11_25_000002_restore_pdp_consent_columns_to_users_table.php';
            $this->assertFileExists($path);
            $migration = require $path;
            $migration->up();
            $row = (array) $db->table('users')->first();
            $this->assertArrayHasKey('pdp_consent_at', $row);
            $this->assertArrayHasKey('pdp_consent_version', $row);
            $this->assertNull($row['pdp_consent_at']);
            $this->assertNull($row['pdp_consent_version']);
            $db->table('users')->insert(['id' => 2]);
        } finally {
            Facade::clearResolvedInstances();
            Facade::setFacadeApplication(null);
            $capsule->getDatabaseManager()->disconnect();
        }
    }
}

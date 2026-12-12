<?php

declare(strict_types=1);

use Illuminate\Container\Container;
use Illuminate\Database\PostgresConnection;
use PHPUnit\Framework\TestCase;
use Tests\Support\DeadlineFullRestrictedDatabaseManager;

require_once __DIR__.'/../Support/DeadlineFullPostgresIdentity.php';
require_once __DIR__.'/../Support/DeadlineFullPostgresPdoGuard.php';
require_once __DIR__.'/../Support/DeadlineFullRestrictedDatabaseManager.php';

final class DeadlineFullRestrictedDatabaseManagerTest extends TestCase
{
    public function test_rejects_actual_non_postgres_pdo_before_returning_connection(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $connection = new PostgresConnection($pdo);
        $manager = new DeadlineFullRestrictedDatabaseManager(new Container, $connection, $pdo, 'pnj_deadline_'.str_repeat('a', 32));
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('PostgreSQL PDO required.');
        $manager->connection();
    }

    public function test_forbidden_manager_operations_never_connect(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $connection = new PostgresConnection($pdo);
        $manager = new DeadlineFullRestrictedDatabaseManager(new Container, $connection, $pdo, 'pnj_deadline_'.str_repeat('a', 32));
        foreach ([fn () => $manager->connection('other'), fn () => $manager->connection('deadline-full::read'), fn () => $manager->build([]), fn () => $manager->connectUsing('other', []), fn () => $manager->reconnect(), fn () => $manager->purge(), fn () => $manager->disconnect(), fn () => $manager->setDefaultConnection('other'), fn () => $manager->extend('pgsql', fn () => null), fn () => $manager->setReconnector(fn () => null), fn () => $connection->reconnect()] as $attempt) {
            try {
                $attempt();
                self::fail('Forbidden operation succeeded.');
            } catch (RuntimeException $exception) {
                self::assertStringContainsString('forbidden', strtolower($exception->getMessage()));
            }
        }
    }

    public function test_rejects_changed_connection_pdo(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $connection = new PostgresConnection($pdo);
        $manager = new DeadlineFullRestrictedDatabaseManager(new Container, $connection, $pdo, 'pnj_deadline_'.str_repeat('a', 32));
        $connection->setPdo(new PDO('sqlite::memory:'));
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Connection changed.');
        $manager->connection();
    }
}

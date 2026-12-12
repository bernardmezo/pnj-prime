<?php

declare(strict_types=1);

use Illuminate\Container\Container;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\DatabaseServiceProvider;
use Illuminate\Database\PostgresConnection;
use Illuminate\Foundation\Application;
use PHPUnit\Framework\TestCase;
use Tests\Support\DeadlineFullBootstrap;
use Tests\Support\DeadlineFullRestrictedDatabaseManager;

require_once __DIR__.'/../Support/DeadlineFullPostgresIdentity.php';
require_once __DIR__.'/../Support/DeadlineFullPostgresPdoGuard.php';
require_once __DIR__.'/../Support/DeadlineFullRestrictedDatabaseManager.php';

final class DeadlineFullBootstrapBindingSafetyTest extends TestCase
{
    public function test_registered_framework_provider_does_not_replace_restricted_manager_on_bootstrap_registration(): void
    {
        $app = new Application(dirname(__DIR__, 2));
        $pdo = new PDO('sqlite::memory:');
        $restricted = new DeadlineFullRestrictedDatabaseManager($app, new PostgresConnection($pdo), $pdo, 'pnj_deadline_'.str_repeat('a', 32));
        require_once __DIR__.'/../Support/DeadlineFullBootstrap.php';
        DeadlineFullBootstrap::install($app, $restricted);

        $app->register(DatabaseServiceProvider::class);

        self::assertSame($restricted, $app->make('db'));
        self::assertSame($restricted, $app->make(DatabaseManager::class));
    }

    public function test_framework_provider_replaces_a_previously_bound_restricted_manager(): void
    {
        // No application bootstrap, environment file, or PostgreSQL connection.
        $app = new Container;
        $pdo = new PDO('sqlite::memory:');
        $restricted = new DeadlineFullRestrictedDatabaseManager(
            $app,
            new PostgresConnection($pdo),
            $pdo,
            'pnj_deadline_'.str_repeat('a', 32),
        );
        $app->instance('db', $restricted);
        self::assertSame($restricted, $app->make('db'));

        (new DatabaseServiceProvider($app))->register();

        self::assertNotSame($restricted, $app->make('db'));
        self::assertInstanceOf(DatabaseManager::class, $app->make('db'));
        self::assertNotInstanceOf(DeadlineFullRestrictedDatabaseManager::class, $app->make('db'));
    }
}

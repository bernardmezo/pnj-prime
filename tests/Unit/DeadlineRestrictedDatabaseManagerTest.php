<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use Tests\Support\DeadlineRestrictedDatabaseManager;

require_once __DIR__.'/../Support/DeadlineRestrictedDatabaseManager.php';

final class DeadlineRestrictedDatabaseManagerTest extends TestCase
{
    public function test_race_harness_installs_restricted_manager_before_bootstrap_in_each_process(): void
    {
        $source = file_get_contents(__DIR__.'/../Support/deadline-real-race.php');
        self::assertIsString($source);
        $start = strpos($source, 'function raceApp(');
        $end = strpos($source, 'function act(', $start);
        self::assertIsInt($start);
        self::assertIsInt($end);
        $app = substr($source, $start, $end - $start);
        $guard = strpos($app, 'new DeadlineRestrictedDatabaseManager(');
        $bootstrap = strpos($app, '->bootstrap()');
        self::assertIsInt($guard, 'The race harness must install the restricted database manager.');
        self::assertIsInt($bootstrap);
        self::assertLessThan($bootstrap, $guard, 'The manager must be installed before bootstrap.');
        self::assertStringContainsString("\$app->instance('db', \$manager)", $app);
        self::assertStringContainsString('Guard::assertSafe($manager->connection()->getPdo(), $schema)', $app);
        self::assertSame(2, substr_count($source, 'raceApp($'));
    }

    public function test_forbidden_manager_entry_points_fail_closed_without_connecting(): void
    {
        $manager = (new ReflectionClass(DeadlineRestrictedDatabaseManager::class))->newInstanceWithoutConstructor();
        $attempts = [
            fn () => $manager->connection('other'),
            fn () => $manager->connection('deadline-isolated::read'),
            fn () => $manager->build(['driver' => 'pgsql', 'database' => 'other']),
            fn () => $manager->connectUsing('other', ['driver' => 'pgsql']),
            fn () => $manager->reconnect(),
            fn () => $manager->setDefaultConnection('other'),
            fn () => $manager->extend('pgsql', fn () => null),
            fn () => $manager->setReconnector(fn () => null),
            fn () => $manager->purge(),
            fn () => $manager->disconnect(),
        ];
        foreach ($attempts as $attempt) {
            try {
                $attempt();
                self::fail('Forbidden database operation succeeded.');
            } catch (RuntimeException $exception) {
                self::assertSame('Database operation forbidden by deadline harness.', $exception->getMessage());
            }
        }
    }
}

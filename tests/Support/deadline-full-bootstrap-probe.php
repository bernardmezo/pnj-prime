<?php

declare(strict_types=1);

// Real application console bootstrap, no .env, commands, migrations, or child processes.
require dirname(__DIR__, 2).'/vendor/autoload.php';
require __DIR__.'/DeadlineFullPostgresIdentity.php';
require __DIR__.'/DeadlineFullPostgresPdoGuard.php';
require __DIR__.'/DeadlineFullRestrictedDatabaseManager.php';
require __DIR__.'/DeadlineFullBootstrap.php';

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\DatabaseServiceProvider;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\PostgresConnection;
use Illuminate\Support\Facades\DB;
use Tests\Support\DeadlineFullBootstrap;
use Tests\Support\DeadlineFullPostgresPdoGuard as Guard;
use Tests\Support\DeadlineFullRestrictedDatabaseManager;

$pdo = null;
$schema = null;
$failed = false;
try {
    $pdo = new PDO('pgsql:host=127.0.0.1;port=5432;dbname=pnj_deadline_full_test', 'pnj_deadline_test', null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    Guard::assertCanCreateSchema($pdo);
    $schema = 'pnj_deadline_'.bin2hex(random_bytes(16));
    $pdo->beginTransaction();
    $pdo->exec('CREATE SCHEMA "'.$schema.'"');
    $pdo->exec('SET LOCAL search_path TO "'.$schema.'"');
    Guard::assertSafe($pdo, $schema);

    // Prevent .env and cached configuration/manifest access in the repository.
    $scratch = getenv('TMPDIR');
    if (! is_string($scratch) || ! is_dir($scratch)) {
        throw new RuntimeException('Scratch directory required.');
    }
    $scratch = str_replace('\\', '/', $scratch);
    $unique = 'deadline-bootstrap-'.bin2hex(random_bytes(16));
    putenv('APP_ENV=testing');
    putenv('APP_CONFIG_CACHE='.$scratch.'/'.$unique.'-config.php');
    putenv('APP_SERVICES_CACHE='.$scratch.'/'.$unique.'-services.php');
    putenv('APP_PACKAGES_CACHE='.$scratch.'/'.$unique.'-packages.php');
    putenv('APP_MAINTENANCE_DRIVER=file');
    $app = require dirname(__DIR__, 2).'/bootstrap/app.php';
    $app->addAbsoluteCachePathPrefix($scratch.'/');
    $app->useEnvironmentPath($scratch);
    $app->loadEnvironmentFrom($unique.'-missing-env');
    $connection = new PostgresConnection($pdo, 'pnj_deadline_full_test', '', ['name' => 'deadline-full']);
    $manager = new DeadlineFullRestrictedDatabaseManager($app, $connection, $pdo, $schema);
    DeadlineFullBootstrap::install($app, $manager);
    $app->make(Kernel::class)->bootstrap();
    if (! $app->isBooted() || $app->make('db') !== $manager || $app->make(DatabaseManager::class) !== $manager
        || Model::getConnectionResolver() !== $manager || DB::getFacadeRoot() !== $manager
        || $app->getProvider(DatabaseServiceProvider::class) === null || $manager->connection() !== $connection
        || $manager->connection('deadline-full') !== $connection || $connection->getPdo() !== $pdo) {
        throw new RuntimeException('Bootstrap binding identity mismatch.');
    }
    echo "PASS real Laravel console bootstrap retained guarded manager and PDO through provider registration and boot.\n";
    $attempts = [
        'named' => fn () => DB::connection('other'),
        'read suffix' => fn () => DB::connection('deadline-full::read'),
        'dynamic build' => fn () => DB::build(['driver' => 'sqlite', 'database' => ':memory:']),
        'dynamic connectUsing' => fn () => $manager->connectUsing('other', ['driver' => 'sqlite']),
        'manager reconnect' => fn () => DB::reconnect(),
        'connection reconnect' => fn () => $connection->reconnect(),
        'purge' => fn () => DB::purge(),
    ];
    foreach ($attempts as $name => $attempt) {
        try {
            $attempt();
        } catch (RuntimeException $e) {
            if (! str_contains(strtolower($e->getMessage()), 'forbidden')) {
                throw $e;
            }
            echo 'PASS denied '.$name.PHP_EOL;

            continue;
        }
        throw new LogicException('Unexpectedly permitted '.$name);
    }
    Guard::assertSafe($pdo, $schema);
    if (! $pdo->inTransaction()) {
        throw new RuntimeException('Transaction unexpectedly ended.');
    }
} catch (Throwable $e) {
    fwrite(STDERR, 'FAIL: '.get_class($e).': '.$e->getMessage().PHP_EOL);
    $failed = true;
} finally {
    if ($pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ($pdo instanceof PDO && $schema !== null) {
        $q = $pdo->prepare('SELECT EXISTS (SELECT 1 FROM pg_namespace WHERE nspname = ?)');
        $q->execute([$schema]);
        if ($q->fetchColumn()) {
            fwrite(STDERR, "FAIL schema remains after rollback.\n");
            $failed = true;
        } else {
            echo "PASS schema absent after rollback.\n";
        }
    }
}
exit($failed ? 1 : 0);

<?php

declare(strict_types=1);

// Standalone rehearsal: deliberately does not bootstrap the application or load .env.
require dirname(__DIR__, 2).'/vendor/autoload.php';
require __DIR__.'/DeadlineFullPostgresIdentity.php';
require __DIR__.'/DeadlineFullPostgresPdoGuard.php';

use Illuminate\Container\Container;
use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Database\PostgresConnection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Facade;
use Tests\Support\DeadlineFullPostgresPdoGuard;

final class FullSchemaResolver implements ConnectionResolverInterface
{
    public function __construct(private readonly PostgresConnection $connection, private readonly PDO $pdo, private readonly string $schema) {}

    private function assertConnection(): void
    {
        if ($this->connection->getPdo() !== $this->pdo || $this->connection->getReadPdo() !== $this->pdo || ! $this->pdo->inTransaction() || $this->connection->transactionLevel() < 1) {
            throw new RuntimeException('Connection or transaction changed.');
        }
        DeadlineFullPostgresPdoGuard::assertSafe($this->pdo, $this->schema);
    }

    public function connection($name = null)
    {
        if ($name !== null && $name !== 'isolated') {
            throw new RuntimeException('Other connections forbidden.');
        }

        $this->assertConnection();

        return $this->connection;
    }

    public function getDefaultConnection() { return 'isolated'; }

    public function setDefaultConnection($name) { throw new RuntimeException('Changing connection forbidden.'); }

    public function __call($method, $arguments)
    {
        // Permit only APIs exercised by the reviewed migration files.
        if (! in_array($method, ['getDriverName', 'statement', 'table', 'transaction', 'scalar'], true)) {
            throw new RuntimeException('Database manager operation forbidden: '.$method);
        }

        return $this->connection()->$method(...$arguments);
    }
}

$pdo = null;
$schema = null;
try {
    $pdo = new PDO('pgsql:host=127.0.0.1;port=5432;dbname=pnj_deadline_full_test', 'pnj_deadline_test', null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    DeadlineFullPostgresPdoGuard::assertCanCreateSchema($pdo);
    if ((bool) $pdo->query("SELECT EXISTS (SELECT 1 FROM pg_extension WHERE extname = 'btree_gist')")->fetchColumn()) {
        throw new RuntimeException('Existing btree_gist outside the isolated schema is forbidden.');
    }
    $db = new PostgresConnection($pdo, 'pnj_deadline_full_test', '', ['name' => 'isolated']);
    $db->setReconnector(static function (): never { throw new RuntimeException('Reconnect forbidden.'); });
    $schema = 'pnj_deadline_'.bin2hex(random_bytes(16));
    $resolver = new FullSchemaResolver($db, $pdo, $schema);
    Model::setConnectionResolver($resolver);
    $db->beginTransaction();
    $pdo->exec('CREATE SCHEMA "'.$schema.'"');
    $pdo->exec('SET LOCAL search_path TO "'.$schema.'"');
    DeadlineFullPostgresPdoGuard::assertSafe($pdo, $schema);
    $pdo->exec('CREATE EXTENSION btree_gist WITH SCHEMA "'.$schema.'"');
    $stmt = $pdo->query("SELECT n.nspname FROM pg_extension e JOIN pg_namespace n ON n.oid=e.extnamespace WHERE e.extname='btree_gist'");
    if ($stmt->fetchColumn() !== $schema) {
        throw new RuntimeException('Extension not in isolated schema.');
    }

    $app = new Container;
    $app->instance('db', $resolver);
    $app->instance('db.schema', $resolver->connection()->getSchemaBuilder());
    Facade::setFacadeApplication($app);

    try {
        $resolver->connection('unsafe');
        throw new LogicException('Unsafe connection unexpectedly accepted.');
    } catch (RuntimeException $e) {
        if ($e->getMessage() !== 'Other connections forbidden.') { throw $e; }
        echo "PASS unsafe named connection rejected.\n";
    }
    try {
        DeadlineFullPostgresPdoGuard::assertCanCreateSchema(new PDO('sqlite::memory:'));
        throw new LogicException('Unsafe PDO unexpectedly accepted.');
    } catch (RuntimeException $e) {
        if ($e->getMessage() !== 'PostgreSQL PDO required.') { throw $e; }
        echo "PASS unsafe PDO rejected.\n";
    }

    $files = glob(dirname(__DIR__, 2).'/database/migrations/*.php');
    if ($files === false) { throw new RuntimeException('Cannot enumerate migrations.'); }
    sort($files, SORT_STRING);
    $excluded = array_filter($files, static fn (string $file): bool => str_starts_with(basename($file), '2026_10_13_'));
    $files = array_values(array_diff($files, $excluded));
    if (count($files) === 0) { throw new RuntimeException('Unexpected migration list.'); }
    $draftFiles = glob(dirname(__DIR__, 2).'/database/migrations/draft_29_tables/*.php');
    if ($draftFiles === false) { throw new RuntimeException('Cannot enumerate draft migrations.'); }
    echo 'Excluded draft_29_tables: '.count($draftFiles).' files; top-level draft files: '.count($excluded).'.'.PHP_EOL;
    foreach ($files as $file) {
        DeadlineFullPostgresPdoGuard::assertSafe($pdo, $schema);
        if ($db->getPdo() !== $pdo || $db->getReadPdo() !== $pdo || ! $pdo->inTransaction()) {
            throw new RuntimeException('Connection or transaction changed.');
        }
        $migration = require $file;
        if ($migration->getConnection() !== null) { throw new RuntimeException('Named migration connection forbidden.'); }
        try { $migration->up(); } catch (Throwable $e) { throw new RuntimeException('Migration failed: '.basename($file), 0, $e); }
        echo 'PASS '.basename($file).PHP_EOL;
    }
    echo 'Applied '.count($files).' migrations; excluded '.count($excluded).' draft migrations.'.PHP_EOL;
} catch (Throwable $e) {
    fwrite(STDERR, 'FAIL: '.$e->getMessage().PHP_EOL);
    if ($e->getPrevious()) { fwrite(STDERR, 'Cause: '.$e->getPrevious()->getMessage().PHP_EOL); }
    $failed = true;
} finally {
    if ($pdo instanceof PDO && $pdo->inTransaction()) { $pdo->rollBack(); }
    if ($pdo instanceof PDO && $schema !== null) {
        $stmt = $pdo->prepare('SELECT EXISTS (SELECT 1 FROM pg_namespace WHERE nspname = ?)');
        $stmt->execute([$schema]);
        if ((bool) $stmt->fetchColumn()) { fwrite(STDERR, "FAIL: schema remains after rollback.\n"); $failed = true; }
        else { echo "PASS schema rolled back.\n"; }
    }
}
exit(isset($failed) ? 1 : 0);

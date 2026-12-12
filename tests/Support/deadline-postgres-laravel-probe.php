<?php

declare(strict_types=1);

// Limited integration probe, NOT the complete application deadline/race harness.
// No application bootstrap, .env loading, subprocesses, migrations or reconnects.
require dirname(__DIR__, 2).'/vendor/autoload.php';
require __DIR__.'/DeadlinePostgresIdentity.php';
require __DIR__.'/DeadlinePostgresPdoGuard.php';

use App\Support\ManualInvoiceDeadline;
use Carbon\CarbonImmutable;
use Illuminate\Database\PostgresConnection;
use Tests\Support\DeadlinePostgresPdoGuard;

$pdo = null;
try {
    $pdo = new PDO('pgsql:host=127.0.0.1;port=5432;dbname=pnj_prime_test', 'pnj_deadline_test', null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    DeadlinePostgresPdoGuard::assertCanCreateSchema($pdo);
    $schema = 'pnj_deadline_'.bin2hex(random_bytes(16));
    $pdo->beginTransaction();
    $pdo->exec('CREATE SCHEMA "'.$schema.'"');
    $pdo->exec('SET LOCAL search_path TO "'.$schema.'"');
    DeadlinePostgresPdoGuard::assertSafe($pdo, $schema);

    // Connection uses this exact PDO, with no connector and no reconnect fallback.
    $db = new PostgresConnection($pdo, 'pnj_prime_test', '', ['name' => 'deadline-probe']);
    $db->setReconnector(static function (): never {
        throw new RuntimeException('Reconnect forbidden.');
    });
    if ($db->getPdo() !== $pdo || $db->getReadPdo() !== $pdo) {
        throw new RuntimeException('Unexpected PDO.');
    }
    $db->statement('CREATE TABLE deadline_probe (id bigint PRIMARY KEY, due_at timestamp NOT NULL)');
    $now = CarbonImmutable::parse('2030-01-01 10:00:00', 'UTC');
    $db->table('deadline_probe')->insert(['id' => 1, 'due_at' => $now->addHours(2)->format('Y-m-d H:i:s')]);
    $row = $db->table('deadline_probe')->where('id', 1)->first();
    if (! $row || ! ManualInvoiceDeadline::isWithinReminderWindow(CarbonImmutable::parse($row->due_at, 'UTC'), $now)
        || ManualInvoiceDeadline::isWithinReminderWindow($now, $now)) {
        throw new RuntimeException('Deadline boundary assertion failed.');
    }
    $pdo->rollBack();
    if ((bool) $pdo->query('SELECT EXISTS (SELECT 1 FROM pg_namespace WHERE nspname = '.$pdo->quote($schema).')')->fetchColumn()) {
        throw new RuntimeException('Probe schema remains after rollback.');
    }
    echo "PASS: guarded Laravel PostgreSQL query builder and deadline boundaries; schema rolled back.\n";
} catch (Throwable $e) {
    if ($pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, 'FAIL: '.get_class($e).' code='.$e->getCode()."\n");
    exit(1);
}

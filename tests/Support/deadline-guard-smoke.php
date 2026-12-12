<?php

declare(strict_types=1);

// Isolated guard smoke test only. It cannot launch Artisan or application jobs.
require __DIR__.'/DeadlinePostgresIdentity.php';
require __DIR__.'/DeadlinePostgresPdoGuard.php';

use Tests\Support\DeadlinePostgresPdoGuard;

$pdo = new PDO('pgsql:host=127.0.0.1;port=5432;dbname=pnj_prime_test', 'pnj_deadline_test', null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
DeadlinePostgresPdoGuard::assertCanCreateSchema($pdo);
$schema = 'pnj_deadline_'.bin2hex(random_bytes(16));
$pdo->beginTransaction();
try {
    $pdo->exec('CREATE SCHEMA "'.$schema.'"');
    $pdo->exec('SET LOCAL search_path TO "'.$schema.'"');
    DeadlinePostgresPdoGuard::assertSafe($pdo, $schema);
    $pdo->exec('CREATE TABLE guard_probe (id integer PRIMARY KEY)');
    $pdo->exec('INSERT INTO guard_probe (id) VALUES (1)');
    if ((int) $pdo->query('SELECT count(*) FROM guard_probe')->fetchColumn() !== 1) {
        throw new RuntimeException('Probe assertion failed.');
    }
    $pdo->rollBack();
    if ((bool) $pdo->query('SELECT EXISTS (SELECT 1 FROM pg_namespace WHERE nspname = '.$pdo->quote($schema).')')->fetchColumn()) {
        throw new RuntimeException('Probe schema was not rolled back.');
    }
    echo "PASS: guarded isolated schema write and rollback; no persistent schema.\n";
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, 'FAIL: '.get_class($e).' code='.$e->getCode()."\n");
    exit(1);
}

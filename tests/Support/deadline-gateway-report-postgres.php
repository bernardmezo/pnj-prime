<?php

declare(strict_types=1);

// Standalone guarded PostgreSQL report test; no Laravel bootstrap, dotenv or migrations.
require __DIR__.'/DeadlinePostgresIdentity.php';
require __DIR__.'/DeadlinePostgresPdoGuard.php';

use Tests\Support\DeadlinePostgresPdoGuard as Guard;

$schema = 'pnj_deadline_'.bin2hex(random_bytes(16));
$created = false;
$failed = false;
$pdo = null;
try {
    $pdo = new PDO('pgsql:host=127.0.0.1;port=5432;dbname=pnj_prime_test', 'pnj_deadline_test', null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    Guard::assertCanCreateSchema($pdo);
    $pdo->exec('CREATE SCHEMA "'.$schema.'"');
    $created = true;
    $pdo->exec('SET search_path TO "'.$schema.'"');
    Guard::assertSafe($pdo, $schema);
    $pdo->exec(<<<'SQL'
        CREATE TABLE pengajuan (id bigint PRIMARY KEY, status text);
        CREATE TABLE invoices (id bigint PRIMARY KEY, pengajuan_id bigint, order_id bigint, status text, bank_snapshot jsonb, due_at timestamptz, manual_deadline_cohort boolean);
        CREATE TABLE payments (request_id bigint, status text);
        INSERT INTO pengajuan VALUES (1,'Menunggu Pembayaran'),(2,'Menunggu Pembayaran'),(3,'Lunas'),(4,'Menunggu Pembayaran'),(5,'Menunggu Pembayaran');
        INSERT INTO invoices VALUES
          (1,1,1,'issued','{}',CURRENT_TIMESTAMP - interval '1 day',true),
          (2,2,2,'issued','{}',CURRENT_TIMESTAMP + interval '1 day',true),
          (3,3,3,'issued','{}',CURRENT_TIMESTAMP - interval '1 day',true),
          (4,1,1,'issued','{}',CURRENT_TIMESTAMP - interval '1 day',false),
          (5,4,4,'issued','{}',CURRENT_TIMESTAMP - interval '1 day',true),
          (6,1,NULL,'issued','{}',CURRENT_TIMESTAMP - interval '1 day',true),
          (7,1,1,'draft','{}',CURRENT_TIMESTAMP - interval '1 day',true),
          (8,1,1,'issued',NULL,CURRENT_TIMESTAMP - interval '1 day',true),
          (9,1,1,'issued','{}',NULL,true),
          (10,5,5,'issued','{}',CURRENT_TIMESTAMP,true),
          (11,999,1,'issued','{}',CURRENT_TIMESTAMP - interval '1 day',true);
        INSERT INTO payments VALUES (1,'failed'),(1,'pending'),(2,'settled'),(3,'pending'),(5,'unknown'),(999,'pending');
        SQL);
    // Freeze CURRENT_TIMESTAMP for the equality boundary fixture and report together.
    // Above fixture's equality uses a prior transaction, so reset it in this transaction.
    $pdo->beginTransaction();
    $pdo->exec('UPDATE invoices SET due_at = CURRENT_TIMESTAMP WHERE id = 10');
    $sql = file_get_contents(__DIR__.'/../../docs/manual-deadline-gateway-exclusions.sql');
    if ($sql === false) { throw new RuntimeException('Cannot read report SQL'); }
    $row = $pdo->query($sql)->fetch(PDO::FETCH_ASSOC);
    $actual = array_map('intval', $row);
    $expected = ['excluded_invoices' => 3, 'overdue_or_due' => 2, 'not_yet_due' => 1];
    if ($actual !== $expected) { throw new RuntimeException('Expected '.json_encode($expected).' got '.json_encode($actual)); }
    $pdo->rollBack();
    echo 'PASS report expected=actual '.json_encode($actual)."\n";
} catch (Throwable $e) {
    $failed = true;
    fwrite(STDERR, 'FAIL '.get_class($e).' '.$e->getMessage()."\n");
} finally {
    if ($pdo instanceof PDO && $pdo->inTransaction()) { $pdo->rollBack(); }
    if ($created && $pdo instanceof PDO) {
        try {
            Guard::assertSafe($pdo, $schema);
            $pdo->exec('DROP SCHEMA "'.$schema.'" CASCADE');
            $s = $pdo->prepare('SELECT EXISTS (SELECT 1 FROM pg_namespace WHERE nspname=?)');
            $s->execute([$schema]);
            if ($s->fetchColumn() !== false) { throw new RuntimeException('schema remains'); }
            echo "PASS isolated schema removed\n";
        } catch (Throwable $e) {
            $failed = true;
            fwrite(STDERR, 'CLEANUP FAIL '.$e->getMessage()."\n");
        }
    }
}
exit($failed ? 1 : 0);

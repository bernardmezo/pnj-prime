<?php

declare(strict_types=1);

// Standalone: pgpass authentication only; no application bootstrap or migrations.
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
    // SET changes only this session; the name is generated locally and validated by the guard.
    $pdo->exec('SET search_path TO "'.$schema.'"');
    Guard::assertSafe($pdo, $schema);
    $pdo->beginTransaction();
    Guard::assertSafe($pdo, $schema);
    $pdo->exec("CREATE TABLE pengajuan (id bigint PRIMARY KEY, status text)");
    Guard::assertSafe($pdo, $schema);
    $pdo->exec("CREATE TABLE invoices (id bigint PRIMARY KEY, pengajuan_id bigint, order_id bigint, status text, bank_snapshot jsonb, due_at timestamptz, manual_deadline_cohort boolean)");
    Guard::assertSafe($pdo, $schema);
    $pdo->exec("CREATE TABLE payments (request_id bigint, status text)");
    Guard::assertSafe($pdo, $schema);
    $pdo->exec("CREATE TABLE payment_proofs (order_id bigint, status text)");
    Guard::assertSafe($pdo, $schema);
    $pdo->exec("INSERT INTO pengajuan SELECT n, CASE WHEN n = 20 THEN 'Lunas' ELSE 'Menunggu Pembayaran' END FROM generate_series(1,20) n");
    Guard::assertSafe($pdo, $schema);
    $pdo->exec(<<<'SQL'
        INSERT INTO invoices VALUES
        (1,1,1,'issued','{}',CURRENT_TIMESTAMP,false),
        (2,2,NULL,'issued','{}',NULL,false),
        (3,3,3,'issued','{}',CURRENT_TIMESTAMP + interval '1 day',false),
        (4,4,4,'issued','{}',CURRENT_TIMESTAMP - interval '1 day',false),
        (5,5,NULL,'issued','{}',NULL,false),
        (6,6,6,'issued','{}',CURRENT_TIMESTAMP + interval '1 day',true),
        (7,7,7,'issued','{}',CURRENT_TIMESTAMP,true),
        (8,8,NULL,'issued','{}',NULL,true),
        (9,9,9,'issued','{}',CURRENT_TIMESTAMP - interval '1 day',NULL),
        (10,10,NULL,'issued','{}',NULL,NULL),
        (11,11,11,'issued','{}',CURRENT_TIMESTAMP + interval '1 day',NULL),
        (12,12,12,'issued','{}',CURRENT_TIMESTAMP,true),
        (13,13,13,'draft','{}',CURRENT_TIMESTAMP,false),
        (14,14,14,'issued',NULL,CURRENT_TIMESTAMP,false),
        (15,20,15,'issued','{}',CURRENT_TIMESTAMP,false),
        (16,999,16,'issued','{}',CURRENT_TIMESTAMP,false)
        SQL);
    Guard::assertSafe($pdo, $schema);
    $pdo->exec("INSERT INTO payments VALUES (4,'failed'),(4,'pending'),(5,'settled'),(6,'settled'),(7,'failed'),(8,'pending'),(9,'pending'),(11,'failed'),(13,'pending')");
    Guard::assertSafe($pdo, $schema);
    $pdo->exec("INSERT INTO payment_proofs VALUES (1,'pending'),(1,'rejected'),(4,'pending'),(6,'rejected'),(9,'pending'),(11,'approved')");
    $sql = file_get_contents(__DIR__.'/../../docs/manual-deadline-exceptions-report.sql');
    if ($sql === false) {
        throw new RuntimeException('Cannot read report SQL');
    }
    $actual = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    foreach ($actual as &$row) {
        foreach ($row as $key => $value) {
            if ($key !== 'reason') { $row[$key] = (int) $value; }
        }
    }
    unset($row);
    $expected = [
        ['reason'=>'cohort_false_only','invoices'=>3,'due_or_overdue'=>1,'future_due'=>1,'missing_due'=>1,'missing_order'=>1,'with_proof'=>1],
        ['reason'=>'cohort_false_and_gateway','invoices'=>2,'due_or_overdue'=>1,'future_due'=>0,'missing_due'=>1,'missing_order'=>1,'with_proof'=>1],
        ['reason'=>'cohort_true_gateway','invoices'=>3,'due_or_overdue'=>1,'future_due'=>1,'missing_due'=>1,'missing_order'=>1,'with_proof'=>1],
        ['reason'=>'cohort_unknown','invoices'=>3,'due_or_overdue'=>1,'future_due'=>1,'missing_due'=>1,'missing_order'=>1,'with_proof'=>2],
    ];
    if ($actual !== $expected) {
        throw new RuntimeException('Expected '.json_encode($expected).' got '.json_encode($actual));
    }
    echo 'PASS exact aggregates '.json_encode($actual, JSON_UNESCAPED_SLASHES)."\n";
    $pdo->rollBack();
} catch (Throwable $e) {
    $failed = true;
    fwrite(STDERR, 'FAIL '.get_class($e).' '.$e->getMessage()."\n");
} finally {
    if ($pdo instanceof PDO && $pdo->inTransaction()) { $pdo->rollBack(); }
    if ($created && $pdo instanceof PDO) {
        try {
            Guard::assertSafe($pdo, $schema);
            $pdo->exec('DROP SCHEMA "'.$schema.'" CASCADE');
            $statement = $pdo->prepare('SELECT EXISTS (SELECT 1 FROM pg_namespace WHERE nspname=?)');
            $statement->execute([$schema]);
            if ($statement->fetchColumn() !== false) { throw new RuntimeException('Schema remains'); }
            echo "PASS isolated schema removed\n";
        } catch (Throwable $e) {
            $failed = true;
            fwrite(STDERR, 'CLEANUP FAIL '.$e->getMessage()."\n");
        }
    }
}
exit($failed ? 1 : 0);

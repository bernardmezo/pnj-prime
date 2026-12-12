<?php

declare(strict_types=1);

// Database locking probe only: does not bootstrap Laravel or run business services.
// Each writer creates its own PDO and validates the same dedicated schema.
require __DIR__.'/DeadlinePostgresIdentity.php';
require __DIR__.'/DeadlinePostgresPdoGuard.php';

use Tests\Support\DeadlinePostgresPdoGuard;

function connection(): PDO
{
    return new PDO('pgsql:host=127.0.0.1;port=5432;dbname=pnj_prime_test', 'pnj_deadline_test', null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
}

function isolated(PDO $pdo, string $schema): void
{
    if (! preg_match('/\Apnj_deadline_[a-f0-9]{32}\z/D', $schema)) {
        throw new RuntimeException('Invalid schema');
    }
    $pdo->exec('SET search_path TO "'.$schema.'"');
    DeadlinePostgresPdoGuard::assertSafe($pdo, $schema);
    $pdo->exec("SET lock_timeout = '10s'");
}

if (($argv[1] ?? '') === 'child') {
    try {
        $schema = $argv[2] ?? '';
        $mode = $argv[3] ?? '';
        if (! in_array($mode, ['proof', 'expiry'], true)) {
            throw new RuntimeException('Invalid mode');
        }
        $pdo = connection();
        isolated($pdo, $schema);
        $pdo->beginTransaction();
        echo 'READY '.(int) $pdo->query('SELECT pg_backend_pid()')->fetchColumn()."\n";
        flush();
        $row = $pdo->query('SELECT status, proof FROM race WHERE id = 1 FOR UPDATE')->fetch(PDO::FETCH_ASSOC);
        if ($row['status'] === 'pending' && ! $row['proof']) {
            $pdo->exec($mode === 'proof' ? "UPDATE race SET status='review', proof=true WHERE id=1" : "UPDATE race SET status='cancelled' WHERE id=1");
            $result = 'applied';
        } else {
            $result = 'skipped';
        }
        $pdo->commit();
        echo "RESULT $result\n";
        exit(0);
    } catch (Throwable $e) {
        fwrite(STDERR, 'CHILD FAIL '.get_class($e).' code='.$e->getCode()."\n");
        exit(1);
    }
}

$pdo = null;
$schema = 'pnj_deadline_'.bin2hex(random_bytes(16));
$created = false;
try {
    $pdo = connection();
    DeadlinePostgresPdoGuard::assertCanCreateSchema($pdo);
    $pdo->exec('CREATE SCHEMA "'.$schema.'"');
    $created = true;
    isolated($pdo, $schema);
    $pdo->exec('CREATE TABLE race (id integer PRIMARY KEY, status text NOT NULL, proof boolean NOT NULL)');
    foreach (['proof', 'expiry'] as $winner) {
        $pdo->exec("DELETE FROM race");
        $pdo->exec("INSERT INTO race VALUES (1, 'pending', false)");
        $pdo->beginTransaction();
        $pdo->query('SELECT id FROM race WHERE id=1 FOR UPDATE')->fetch();
        $loser = $winner === 'proof' ? 'expiry' : 'proof';
        $process = proc_open([PHP_BINARY, __FILE__, 'child', $schema, $loser], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes);
        if (! is_resource($process)) {
            throw new RuntimeException('Cannot start child');
        }
        fclose($pipes[0]);
        $line = fgets($pipes[1]);
        if (! preg_match('/^READY (\d+)$/', trim((string) $line), $match)) {
            throw new RuntimeException('Child did not establish guarded connection');
        }
        $check = $pdo->prepare('SELECT :parent = ANY(pg_blocking_pids(:child))');
        $parentPid = (int) $pdo->query('SELECT pg_backend_pid()')->fetchColumn();
        $blocked = false;
        for ($i = 0; $i < 100; $i++) {
            $check->execute(['parent' => $parentPid, 'child' => (int) $match[1]]);
            if ($check->fetchColumn() === true) {
                $blocked = true;
                break;
            }
            usleep(50000);
        }
        if (! $blocked) {
            throw new RuntimeException('Actual lock contention not observed');
        }
        $pdo->exec($winner === 'proof' ? "UPDATE race SET status='review', proof=true WHERE id=1" : "UPDATE race SET status='cancelled' WHERE id=1");
        $pdo->commit();
        $output = stream_get_contents($pipes[1]);
        $error = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exit = proc_close($process);
        $row = $pdo->query('SELECT status, proof FROM race WHERE id=1')->fetch(PDO::FETCH_ASSOC);
        if ($exit !== 0 || trim($output) !== 'RESULT skipped' || $error !== '' || $row['status'] !== ($winner === 'proof' ? 'review' : 'cancelled') || $row['proof'] !== ($winner === 'proof')) {
            throw new RuntimeException('Race outcome assertion failed');
        }
        echo "PASS: $winner first; second writer demonstrably blocked then skipped; final state asserted.\n";
    }
} catch (Throwable $e) {
    if ($pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, 'FAIL '.get_class($e).' code='.$e->getCode().' '.$e->getMessage()."\n");
    $failed = true;
} finally {
    if ($created && $pdo instanceof PDO) {
        try {
            DeadlinePostgresPdoGuard::assertSafe($pdo, $schema);
            $pdo->exec('DROP SCHEMA "'.$schema.'" CASCADE');
            $exists = $pdo->prepare('SELECT EXISTS (SELECT 1 FROM pg_namespace WHERE nspname = ?)');
            $exists->execute([$schema]);
            if ($exists->fetchColumn() !== false) {
                throw new RuntimeException('Schema remains');
            }
            echo "PASS: isolated schema removed.\n";
        } catch (Throwable $cleanup) {
            fwrite(STDERR, 'CLEANUP FAIL '.get_class($cleanup)."\n");
            $failed = true;
        }
    }
}
exit(isset($failed) ? 1 : 0);

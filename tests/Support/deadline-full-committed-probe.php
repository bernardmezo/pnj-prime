<?php

declare(strict_types=1);

// Standalone fixture only: no application bootstrap, environment, or migrations.
require __DIR__.'/DeadlineFullPostgresIdentity.php';
require __DIR__.'/DeadlineFullPostgresPdoGuard.php';

use Tests\Support\DeadlineFullPostgresPdoGuard as Guard;

function connection(): PDO
{
    return new PDO('pgsql:host=127.0.0.1;port=5432;dbname=pnj_deadline_full_test', 'pnj_deadline_test', null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
}

function checkObjects(PDO $pdo, string $schema): void
{
    Guard::assertSafe($pdo, $schema);
    $q = $pdo->prepare("SELECT pg_get_userbyid(e.extowner) AS owner, n.nspname AS schema FROM pg_extension e JOIN pg_namespace n ON n.oid=e.extnamespace WHERE e.extname='btree_gist'");
    $q->execute();
    if ($q->fetch(PDO::FETCH_ASSOC) !== ['owner' => 'pnj_deadline_test', 'schema' => $schema]) {
        throw new RuntimeException('Extension ownership or namespace mismatch.');
    }
    $q = $pdo->prepare("SELECT c.relname, pg_get_userbyid(c.relowner) AS owner, c.relkind FROM pg_class c JOIN pg_namespace n ON n.oid=c.relnamespace WHERE n.nspname=? AND c.relkind IN ('r','p','v','m','f','S') ORDER BY c.relname");
    $q->execute([$schema]);
    if ($q->fetchAll(PDO::FETCH_ASSOC) !== [['relname' => 'probe', 'owner' => 'pnj_deadline_test', 'relkind' => 'r']]) {
        throw new RuntimeException('Unexpected relations or ownership.');
    }
    // Report direct external extension dependencies; DROP ... RESTRICT is the final authority.
    $q = $pdo->query("SELECT count(*) FROM pg_depend d JOIN pg_extension e ON e.oid=d.refobjid AND d.refclassid='pg_extension'::regclass WHERE e.extname='btree_gist' AND d.deptype NOT IN ('i','e')");
    echo 'Extension direct dependent count: '.(int) $q->fetchColumn().PHP_EOL;
}

$schema = $argv[2] ?? '';
$mode = $argv[1] ?? 'parent';
$pdo = null;
$created = false;
try {
    $pdo = connection();
    if ($mode === 'child') {
        if (! preg_match('/\Apnj_deadline_[a-f0-9]{32}\z/D', $schema)) { throw new RuntimeException('Invalid schema.'); }
        $pdo->exec('SET search_path TO "'.$schema.'"');
        checkObjects($pdo, $schema);
        if ((int) $pdo->query('SELECT count(*) FROM probe WHERE id=42')->fetchColumn() !== 1) { throw new RuntimeException('Committed row not visible.'); }
        try {
            $pdo->exec("INSERT INTO probe VALUES (42, '[1,2)')");
            throw new RuntimeException('Exclusion constraint did not reject overlap.');
        } catch (PDOException $e) {
            if ($e->getCode() !== '23P01') { throw $e; }
        }
        echo "PASS independent child saw committed schema and row; exclusion rejected overlap (23P01).\n";
        exit(0);
    }
    if ($mode !== 'parent') { throw new RuntimeException('Invalid mode.'); }
    Guard::assertCanCreateSchema($pdo);
    if ((bool) $pdo->query("SELECT EXISTS (SELECT 1 FROM pg_extension WHERE extname='btree_gist')")->fetchColumn()) { throw new RuntimeException('Preexisting btree_gist forbidden.'); }
    $schema = 'pnj_deadline_'.bin2hex(random_bytes(16));
    $pdo->beginTransaction();
    $pdo->exec('CREATE SCHEMA "'.$schema.'"');
    $pdo->exec('SET LOCAL search_path TO "'.$schema.'"');
    Guard::assertSafe($pdo, $schema);
    $pdo->exec('CREATE EXTENSION btree_gist WITH SCHEMA "'.$schema.'"');
    $pdo->exec('CREATE TABLE probe (id integer NOT NULL, span int4range NOT NULL, EXCLUDE USING gist (id WITH =, span WITH &&))');
    $pdo->exec("INSERT INTO probe VALUES (42, '[1,2)')");
    checkObjects($pdo, $schema);
    $pdo->commit();
    $created = true;
    echo 'Committed schema: '.$schema.PHP_EOL;
    $process = proc_open([PHP_BINARY, __FILE__, 'child', $schema], [0 => ['pipe','r'], 1 => ['pipe','w'], 2 => ['pipe','w']], $pipes);
    if (! is_resource($process)) { throw new RuntimeException('Cannot launch child.'); }
    fclose($pipes[0]);
    $out = stream_get_contents($pipes[1]); fclose($pipes[1]);
    $err = stream_get_contents($pipes[2]); fclose($pipes[2]);
    $status = proc_close($process);
    echo $out;
    if ($status !== 0) { throw new RuntimeException('Child failed: '.$err); }
} catch (Throwable $e) {
    fwrite(STDERR, 'FAIL: '.$e->getMessage().PHP_EOL);
    $failed = true;
} finally {
    if ($pdo instanceof PDO && $pdo->inTransaction()) { $pdo->rollBack(); }
    if ($created && $pdo instanceof PDO) {
        try {
            $pdo->beginTransaction();
            $pdo->exec('SET LOCAL search_path TO "'.$schema.'"');
            checkObjects($pdo, $schema);
            $pdo->exec('DROP TABLE "'.$schema.'".probe RESTRICT');
            $pdo->exec('DROP EXTENSION btree_gist RESTRICT');
            $pdo->exec('DROP SCHEMA "'.$schema.'" RESTRICT');
            $pdo->commit();
            $q = $pdo->prepare("SELECT (SELECT count(*) FROM pg_namespace WHERE nspname=?) + (SELECT count(*) FROM pg_extension WHERE extname='btree_gist')");
            $q->execute([$schema]);
            if ((int) $q->fetchColumn() !== 0) { throw new RuntimeException('Cleanup verification failed.'); }
            echo "PASS restrictive transactional cleanup; schema and extension absent.\n";
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            fwrite(STDERR, 'FAIL cleanup (objects retained): '.$e->getMessage().PHP_EOL);
            $failed = true;
        }
    }
}
exit(isset($failed) ? 1 : 0);

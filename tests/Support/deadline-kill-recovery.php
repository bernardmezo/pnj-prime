<?php

declare(strict_types=1);

// Isolated integration harness. No migrations, dotenv, production connections, or external mail.
require __DIR__.'/../../vendor/autoload.php';
require __DIR__.'/DeadlinePostgresIdentity.php';
require __DIR__.'/DeadlinePostgresPdoGuard.php';
require __DIR__.'/DeadlineRestrictedDatabaseManager.php';

use App\Models\Invoice;
use Illuminate\Database\PostgresConnection;
use Illuminate\Queue\WorkerOptions;
use Illuminate\Support\Facades\DB;
use Tests\Support\DeadlinePostgresPdoGuard as Guard;

function isolatedPdo(string $schema): PDO
{
    if (! preg_match('/\Apnj_deadline_[a-f0-9]{32}\z/D', $schema)) {
        throw new RuntimeException('Invalid schema');
    }
    $pdo = new PDO('pgsql:host=127.0.0.1;port=5432;dbname=pnj_prime_test', 'pnj_deadline_test', null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $pdo->exec('SET search_path TO "'.$schema.'"');
    Guard::assertSafe($pdo, $schema);
    return $pdo;
}

function application(string $schema): object
{
    putenv('APP_CONFIG_CACHE=deadline-nonexistent-config-cache.php');
    $app = require __DIR__.'/../../bootstrap/app.php';
    $app->loadEnvironmentFrom('deadline-nonexistent-env-file');
    $pdo = isolatedPdo($schema);
    $db = new PostgresConnection($pdo, 'pnj_prime_test', '', ['name' => 'deadline-isolated']);
    $db->setReconnector(static function (): void { throw new RuntimeException('Reconnect forbidden'); });
    // Register the framework provider now: its register() normally replaces 'db'.
    // Laravel then skips re-registering it during RegisterProviders.
    $app->register(Illuminate\Database\DatabaseServiceProvider::class);
    $manager = new Tests\Support\DeadlineRestrictedDatabaseManager($app, $db, $schema);
    $app->instance('db', $manager);
    $app->beforeBootstrapping(Illuminate\Foundation\Bootstrap\BootProviders::class, static function ($app) use ($manager): void {
        if ($app['db'] !== $manager) { throw new RuntimeException('Database guard replaced before provider boot'); }
    });
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    if ($app['db'] !== $manager || $manager->connection()->getPdo() !== $pdo) { throw new RuntimeException('Unexpected database manager or PDO'); }
    Guard::assertSafe($manager->connection()->getPdo(), $schema);
    $db->setEventDispatcher($app['events']);
    $app['config']->set('queue.default', 'database');
    $app['config']->set('queue.connections.database', ['driver' => 'database', 'connection' => 'deadline-isolated', 'table' => 'jobs', 'queue' => 'deadline-test', 'retry_after' => 90, 'after_commit' => false]);
    $app['config']->set('queue.failed.driver', 'null');
    $app['config']->set('mail.default', 'array');
    $app['config']->set('mail.mailers.array', ['transport' => 'array']);
    $app['config']->set('mail.from', ['address' => 'test@example.invalid', 'name' => 'Test']);
    $app['config']->set('manual_deadlines.enabled', true);
    return $app;
}

$mode = $argv[1] ?? 'parent';
$schema = $argv[2] ?? '';
try {
    if (in_array($mode, ['child', 'committed', 'retry', 'worker'], true)) {
        $app = application($schema);
        if ($mode === 'child') {
            DB::listen(static function ($event): void {
                if (preg_match('/insert into ["`]?jobs["`]?/i', $event->sql)) {
                    echo "FIRST_ENQUEUE_BARRIER\n";
                    flush();
                    sleep(120);
                    throw new RuntimeException('Barrier timed out');
                }
            });
        }
        if ($mode === 'committed') {
            $exit = $app[Illuminate\Contracts\Console\Kernel::class]->call('invoices:process-deadlines');
            if ($exit !== 0 || DB::transactionLevel() !== 0) { throw new RuntimeException('Command did not commit'); }
            $probe = DB::selectOne('SELECT count(*) AS c FROM jobs');
            echo "COMMITTED_BARRIER jobs=".$probe->c." level=".DB::transactionLevel()."\n";
            flush();
            sleep(120);
            throw new RuntimeException('Committed barrier timed out');
        }
        if ($mode === 'worker') {
            $errors = 0;
            $app['events']->listen(Illuminate\Queue\Events\JobExceptionOccurred::class, static function () use (&$errors): void { $errors++; });
            $app['queue.worker']->runNextJob('database', 'deadline-test', new WorkerOptions(sleep: 0, maxTries: 1));
            if ($errors) { throw new RuntimeException('Worker job failed'); }
            echo 'WORKER array_mail='.count($app['mail.manager']->mailer()->getSymfonyTransport()->messages())."\n";
        } else {
            $exit = $app[Illuminate\Contracts\Console\Kernel::class]->call('invoices:process-deadlines');
            if ($exit !== 0) { throw new RuntimeException('Command failed'); }
            echo "COMMAND_OK\n";
        }
        exit(0);
    }
    if ($mode !== 'parent') { throw new RuntimeException('Invalid mode'); }
    $schema = 'pnj_deadline_'.bin2hex(random_bytes(16));
    $pdo = new PDO('pgsql:host=127.0.0.1;port=5432;dbname=pnj_prime_test', 'pnj_deadline_test', null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    Guard::assertCanCreateSchema($pdo);
    $pdo->exec('CREATE SCHEMA "'.$schema.'"');
    $created = true;
    $pdo->exec('SET search_path TO "'.$schema.'"');
    Guard::assertSafe($pdo, $schema);
    $pdo->exec("CREATE TABLE users (id bigserial primary key, name text, email text); CREATE TABLE pengajuan (id bigserial primary key, buyer_id bigint, status text); CREATE TABLE invoices (id bigserial primary key, pengajuan_id bigint, order_id bigint, invoice_number text, status text, bank_snapshot jsonb, manual_deadline_cohort boolean, due_at timestamp, reminded_at timestamp, created_at timestamp, updated_at timestamp); CREATE TABLE payments (id bigserial primary key, request_id bigint); CREATE TABLE payment_proofs (id bigserial primary key, order_id bigint); CREATE TABLE jobs (id bigserial primary key, queue varchar(255), payload text, attempts smallint, reserved_at integer, available_at integer, created_at integer); CREATE TABLE notifications (id uuid primary key, type text, notifiable_type text, notifiable_id bigint, data text, read_at timestamp null, created_at timestamp null, updated_at timestamp null)");
    $pdo->exec("INSERT INTO users(id,name,email) VALUES(1,'Test','test@example.invalid'); INSERT INTO pengajuan(id,buyer_id,status) VALUES(1,1,'Menunggu Pembayaran'); INSERT INTO invoices(id,pengajuan_id,order_id,invoice_number,status,bank_snapshot,manual_deadline_cohort,due_at) VALUES(1,1,1,'TEST-1','issued','{\"bank\":\"test\"}',true,now() + interval '1 hour')");
    $app = application($schema);
    DB::table('invoices')->where('id', 1)->update(['due_at' => now()->addHour()->format('Y-m-d H:i:s')]);
    $launch = static function (string $childMode) use ($schema): array {
        $process = proc_open([PHP_BINARY, __FILE__, $childMode, $schema], [['pipe','r'],['pipe','w'],['pipe','w']], $pipes);
        if (! is_resource($process)) { throw new RuntimeException('Launch failed'); }
        fclose($pipes[0]);
        return [$process, $pipes];
    };
    [$process, $pipes] = $launch('child');
    stream_set_timeout($pipes[1], 30);
    $line = fgets($pipes[1]);
    if ($line !== "FIRST_ENQUEUE_BARRIER\n") { proc_terminate($process, 9); $err = stream_get_contents($pipes[2]); fclose($pipes[1]); fclose($pipes[2]); proc_close($process); throw new RuntimeException('Missing first enqueue barrier: '.trim((string) $line).' '.trim($err)); }
    echo $line;
    proc_terminate($process, 9);
    $out = stream_get_contents($pipes[1]); $err = stream_get_contents($pipes[2]); fclose($pipes[1]); fclose($pipes[2]);
    $exit = proc_close($process);
    echo "KILLED child_exit=$exit\n";
    if ($exit === 0 || $out !== '' || $err !== '') { throw new RuntimeException('Unexpected killed child output'); }
    $state = static function () use ($pdo, $schema): array {
        Guard::assertSafe($pdo, $schema);
        return $pdo->query('SELECT (SELECT count(*) FROM jobs) AS jobs, (SELECT count(*) FROM notifications) AS notifications, (SELECT reminded_at IS NOT NULL FROM invoices WHERE id=1) AS reminded')->fetch(PDO::FETCH_ASSOC);
    };
    $s = $state();
    if ((int) $s['jobs'] !== 0 || (int) $s['notifications'] !== 0 || $s['reminded'] !== false) { throw new RuntimeException('Rollback assertion failed'); }
    echo "PASS killed transaction jobs=0 notifications=0 reminder=null\n";
    $run = static function (string $mode) use ($launch): void {
        [$p, $pipes] = $launch($mode);
        $out = stream_get_contents($pipes[1]); $err = stream_get_contents($pipes[2]); fclose($pipes[1]); fclose($pipes[2]); $exit = proc_close($p);
        if ($exit !== 0 || $err !== '') { throw new RuntimeException('Child '.$mode.' failed: '.$out.' '.$err); }
        echo $out;
    };
    // Committed-transaction phase: kill the child *after* the enqueue transaction
    // has committed but before it exits. The reminder must survive the kill.
    DB::table('invoices')->where('id', 1)->update(['reminded_at' => null, 'due_at' => now()->addHour()->format('Y-m-d H:i:s')]);
    [$process, $pipes] = $launch('committed');
    stream_set_timeout($pipes[1], 120);
    $line = fgets($pipes[1]);
    if ($line !== "COMMITTED_BARRIER jobs=2 level=0\n") {
        proc_terminate($process, 9);
        $err = stream_get_contents($pipes[2]); fclose($pipes[1]); fclose($pipes[2]); proc_close($process);
        throw new RuntimeException('Missing committed barrier: '.trim((string) $line).' '.trim($err));
    }
    echo $line;
    proc_terminate($process, 9);
    $out = stream_get_contents($pipes[1]); $err = stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]);
    $exit = proc_close($process);
    echo "KILLED committed_exit=$exit\n";
    // Real OS kill => child cannot print more; also assert via per-process PDO.
    if ($exit === 0 || $out !== '' || $err !== '') { throw new RuntimeException('Unexpected killed committed child output'); }
    $s = $state();
    if ((int) $s['jobs'] !== 2 || $s['reminded'] !== true) { throw new RuntimeException('Committed kill assertion failed: '.json_encode($s)); }
    echo "PASS committed kill jobs=2 reminder=set\n";
    $run('retry');
    $s = $state();
    if ((int) $s['jobs'] !== 2 || (int) $s['notifications'] !== 0 || $s['reminded'] !== true) { throw new RuntimeException('Post-committed retry assertion failed: '.json_encode($s)); }
    echo "PASS post-committed retry no duplicates jobs=2\n";
    $run('worker'); $run('worker');
    $s = $state();
    if ((int) $s['jobs'] !== 0 || (int) $s['notifications'] !== 1) { throw new RuntimeException('Worker assertion failed'); }
    echo "PASS workers jobs=0 notifications=1\n";
} catch (Throwable $e) {
    $failed = true;
    fwrite(STDERR, 'FAIL '.get_class($e).': '.$e->getMessage()."\n");
} finally {
    if (! empty($created)) {
        try {
            Guard::assertSafe($pdo, $schema);
            $pdo->exec('DROP SCHEMA "'.$schema.'" CASCADE');
            $q = $pdo->prepare('SELECT EXISTS (SELECT 1 FROM pg_namespace WHERE nspname=?)'); $q->execute([$schema]);
            if ($q->fetchColumn() !== false) { throw new RuntimeException('Schema still exists'); }
            echo "PASS isolated schema removed\n";
        } catch (Throwable $e) { $failed = true; fwrite(STDERR, 'CLEANUP FAIL '.$e->getMessage()."\n"); }
    }
}
exit(! empty($failed) ? 1 : 0);


<?php

declare(strict_types=1);

// Isolated PostgreSQL integration probe: no dotenv, migrations, external mail, or production connection.
require dirname(__DIR__, 2).'/vendor/autoload.php';
require __DIR__.'/DeadlinePostgresIdentity.php';
require __DIR__.'/DeadlinePostgresPdoGuard.php';
require __DIR__.'/DeadlineRestrictedDatabaseManager.php';

use App\Models\Invoice;
use App\Models\User;
use App\Notifications\ManualInvoiceReminder;
use App\Support\ManualInvoiceReminderRetry;
use Illuminate\Database\PostgresConnection;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Queue\DatabaseQueue;
use Illuminate\Queue\WorkerOptions;
use Tests\Support\DeadlinePostgresPdoGuard as Guard;
use Tests\Support\DeadlineRestrictedDatabaseManager;

function probePdo(?string $schema = null): PDO
{
    $pdo = new PDO('pgsql:host=127.0.0.1;port=5432;dbname=pnj_prime_test', 'pnj_deadline_test', null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    if ($schema === null) { Guard::assertCanCreateSchema($pdo); return $pdo; }
    if (! preg_match('/\Apnj_deadline_[a-f0-9]{32}\z/D', $schema)) { throw new RuntimeException('Invalid schema'); }
    $pdo->exec('SET search_path TO "'.$schema.'"');
    Guard::assertSafe($pdo, $schema);
    return $pdo;
}

function probeDb(PDO $pdo): PostgresConnection
{
    $db = new PostgresConnection($pdo, 'pnj_prime_test', '', ['name' => 'deadline-isolated', 'driver' => 'pgsql']);
    $db->setReconnector(static function (): never { throw new RuntimeException('Reconnect forbidden'); });
    return $db;
}

function probeApp(string $schema): object
{
    putenv('APP_CONFIG_CACHE=deadline-nonexistent-config-cache.php');
    $app = require dirname(__DIR__, 2).'/bootstrap/app.php';
    $app->loadEnvironmentFrom('deadline-nonexistent-env-file');
    $pdo = probePdo($schema);
    $db = probeDb($pdo);
    $app->register(Illuminate\Database\DatabaseServiceProvider::class);
    $manager = new DeadlineRestrictedDatabaseManager($app, $db, $schema);
    $app->instance('db', $manager);
    $app->beforeBootstrapping(Illuminate\Foundation\Bootstrap\BootProviders::class, static function ($app) use ($manager): void {
        if ($app['db'] !== $manager) { throw new RuntimeException('Database guard replaced'); }
    });
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    if ($app['db'] !== $manager || $manager->connection()->getPdo() !== $pdo || $db->getReadPdo() !== $pdo) { throw new RuntimeException('Unexpected PDO'); }
    Guard::assertSafe($pdo, $schema);
    $app['config']->set('queue.default', 'database');
    $app['config']->set('queue.connections.database', ['driver' => 'database', 'connection' => 'deadline-isolated', 'table' => 'jobs', 'queue' => 'deadline-test', 'retry_after' => 90, 'after_commit' => false]);
    $app['config']->set('queue.failed.driver', 'null');
    return $app;
}

$mode = $argv[1] ?? 'parent';
$schema = $argv[2] ?? '';
$uuid = '12345678-1234-4234-8234-123456789abc';
if ($mode === 'first' || $mode === 'second') {
    try {
        $pdo = probePdo($schema); $db = probeDb($pdo); $queue = new DatabaseQueue($db, 'jobs');
        $pid = (int) $pdo->query('SELECT pg_backend_pid()')->fetchColumn();
        if ($mode === 'first') {
            $db->beginTransaction();
            (new ManualInvoiceReminderRetry)->retry($db, $queue, 'database', 'failed_jobs', $uuid);
            echo "LOCKED $pid\n"; flush();
            if (trim((string) fgets(STDIN)) !== 'commit') { throw new RuntimeException('Commit not authorized'); }
            $db->commit(); echo "SUCCESS\n";
        } else {
            echo "READY $pid\n"; flush();
            try { (new ManualInvoiceReminderRetry)->retry($db, $queue, 'database', 'failed_jobs', $uuid); echo "UNEXPECTED SUCCESS\n"; exit(1); }
            catch (RuntimeException $e) {
                if ($e->getMessage() !== 'Failed job not found or not a supported manual invoice reminder.') { throw $e; }
                echo "REJECTED\n";
            }
        }
        exit(0);
    } catch (Throwable $e) { fwrite(STDERR, 'CHILD FAIL '.get_class($e).' '.$e->getMessage()."\n"); exit(1); }
}
if ($mode === 'worker') {
    try {
        $app = probeApp($schema); $errors = 0; $processed = 0;
        $app['events']->listen(Illuminate\Queue\Events\JobExceptionOccurred::class, static function () use (&$errors): void { $errors++; });
        $app['events']->listen(Illuminate\Queue\Events\JobProcessed::class, static function () use (&$processed): void { $processed++; });
        $app['queue.worker']->runNextJob('database', 'deadline-test', new WorkerOptions(sleep: 0, maxTries: 1));
        if ($errors !== 0 || $processed !== 1) { throw new RuntimeException("Worker errors=$errors processed=$processed"); }
        echo "WORKER processed=$processed errors=$errors\n"; exit(0);
    } catch (Throwable $e) { fwrite(STDERR, 'WORKER FAIL '.get_class($e).' '.$e->getMessage()."\n"); exit(1); }
}
if ($mode !== 'parent') { fwrite(STDERR, "Unknown mode\n"); exit(1); }

$schema = 'pnj_deadline_'.bin2hex(random_bytes(16)); $created = false; $failed = false; $pdo = null; $children = [];
try {
    $pdo = probePdo(); $pdo->exec('CREATE SCHEMA "'.$schema.'"'); $created = true;
    $pdo->exec('SET search_path TO "'.$schema.'"'); Guard::assertSafe($pdo, $schema);
    $pdo->exec("CREATE TABLE users (id bigint primary key, name text, email text); CREATE TABLE pengajuan (id bigint primary key, buyer_id bigint, status text); CREATE TABLE invoices (id bigint primary key, pengajuan_id bigint, order_id bigint, invoice_number text, status text, bank_snapshot jsonb, manual_deadline_cohort boolean, due_at timestamp, reminded_at timestamp, created_at timestamp, updated_at timestamp); CREATE TABLE payments (id bigserial primary key, request_id bigint, status text); CREATE TABLE payment_proofs (id bigserial primary key, order_id bigint); CREATE TABLE jobs (id bigserial primary key, queue text, payload text, attempts smallint, reserved_at integer, available_at integer, created_at integer); CREATE TABLE failed_jobs (uuid text primary key, connection text, queue text, payload text); CREATE TABLE notifications (id uuid primary key, type text, notifiable_type text, notifiable_id bigint, data text, read_at timestamp, created_at timestamp, updated_at timestamp)");
    $pdo->exec("INSERT INTO users VALUES (7,'Fixture','fixture@example.invalid'); INSERT INTO pengajuan VALUES (1,7,'Menunggu Pembayaran'); INSERT INTO invoices(id,pengajuan_id,order_id,invoice_number,status,bank_snapshot,manual_deadline_cohort,due_at) VALUES (9,1,1,'TEST','issued','{\"bank\":\"test\"}',true,now() + interval '1 hour')");
    $due = gmdate('Y-m-d H:i:s', time() + 3600);
    $s = $pdo->prepare('UPDATE invoices SET due_at=? WHERE id=9'); $s->execute([$due]);
    $buyer = new User; $buyer->id = 7; $invoice = new Invoice; $invoice->setDateFormat('Y-m-d H:i:s'); $invoice->setRawAttributes(['id'=>9,'due_at'=>$due]);
    $notification = new ManualInvoiceReminder($invoice); $notification->id = $uuid; $notification->beforeCommit();
    $job = new SendQueuedNotifications($buyer, $notification, ['database']);
    $payload = json_encode(['displayName'=>ManualInvoiceReminder::class,'job'=>'Illuminate\\Queue\\CallQueuedHandler@call','data'=>['commandName'=>SendQueuedNotifications::class,'command'=>serialize($job)]], JSON_THROW_ON_ERROR);
    $s = $pdo->prepare('INSERT INTO failed_jobs VALUES (?, ?, ?, ?)'); $s->execute([$uuid, 'database', 'deadline-test', $payload]);
    $launch = static function (string $mode) use ($schema, &$children): array {
        $p = proc_open([PHP_BINARY, __FILE__, $mode, $schema], [['pipe','r'],['pipe','w'],['pipe','w']], $pipes);
        if (! is_resource($p)) { throw new RuntimeException('Child launch failed'); }
        $children[] = [$p, $pipes]; return [$p, $pipes];
    };
    [$a, $ap] = $launch('first'); $line = trim((string) fgets($ap[1]));
    if (! preg_match('/^LOCKED (\d+)$/', $line, $m)) { throw new RuntimeException('First child did not lock: '.$line.' '.stream_get_contents($ap[2])); } $pid1 = (int) $m[1];
    [$b, $bp] = $launch('second'); $line = trim((string) fgets($bp[1]));
    if (! preg_match('/^READY (\d+)$/', $line, $m)) { throw new RuntimeException('Second child not ready: '.$line); } $pid2 = (int) $m[1];
    $check = $pdo->prepare('SELECT ? = ANY(pg_blocking_pids(?))'); $blocked = false;
    for ($i=0; $i<100; $i++) { $check->execute([$pid1, $pid2]); if ($check->fetchColumn() === true) { $blocked = true; break; } usleep(50000); }
    if (! $blocked || $pid1 === $pid2) { throw new RuntimeException('No independently observed blocking'); }
    echo "PASS pg_blocking_pids: second=$pid2 blocked by first=$pid1\n";
    fwrite($ap[0], "commit\n"); fflush($ap[0]);
    foreach ([[$a,$ap,'SUCCESS'],[$b,$bp,'REJECTED']] as [$proc,$pipes,$expected]) {
        fclose($pipes[0]); $out = stream_get_contents($pipes[1]); $err = stream_get_contents($pipes[2]); fclose($pipes[1]); fclose($pipes[2]); $exit = proc_close($proc);
        if ($exit !== 0 || trim($out) !== $expected || $err !== '') { throw new RuntimeException('Child result '.json_encode([$exit,$out,$err])); }
    }
    $children = [];
    if ((int) $pdo->query('SELECT count(*) FROM failed_jobs')->fetchColumn() !== 0 || (int) $pdo->query('SELECT count(*) FROM jobs')->fetchColumn() !== 1 || $pdo->query('SELECT payload FROM jobs')->fetchColumn() !== $payload) { throw new RuntimeException('Retry count or payload mismatch'); }
    echo "PASS concurrent retry: success=1 rejected=1 jobs=1 failed_jobs=0 payload=unchanged\n";
    [$w,$wp] = $launch('worker'); fclose($wp[0]); $out=stream_get_contents($wp[1]); $err=stream_get_contents($wp[2]); fclose($wp[1]); fclose($wp[2]); $exit=proc_close($w); $children=[];
    if ($exit !== 0 || $err !== '') { throw new RuntimeException('Worker failed '.json_encode([$exit,$out,$err])); }
    echo $out;
    $jobs=(int) $pdo->query('SELECT count(*) FROM jobs')->fetchColumn(); $notifications=(int) $pdo->query('SELECT count(*) FROM notifications')->fetchColumn();
    if ($jobs !== 0 || $notifications !== 1) { throw new RuntimeException("Unexpected worker outcome jobs=$jobs notifications=$notifications"); }
    echo "PASS worker outcome: jobs=$jobs notifications=$notifications\n";
} catch (Throwable $e) { $failed=true; fwrite(STDERR, 'FAIL '.get_class($e).' '.$e->getMessage()."\n"); }
finally {
    foreach ($children as [$p,$pipes]) { foreach ($pipes as $pipe) { if (is_resource($pipe)) { fclose($pipe); } } if (is_resource($p)) { proc_terminate($p); proc_close($p); } }
    if ($created && $pdo instanceof PDO) {
        try { Guard::assertSafe($pdo,$schema); $pdo->exec('DROP SCHEMA "'.$schema.'" CASCADE'); $s=$pdo->prepare('SELECT EXISTS (SELECT 1 FROM pg_namespace WHERE nspname=?)'); $s->execute([$schema]); if ($s->fetchColumn() !== false) { throw new RuntimeException('Schema remains'); } echo "PASS isolated schema removed\n"; }
        catch (Throwable $e) { $failed=true; fwrite(STDERR,'CLEANUP FAIL '.$e->getMessage()."\n"); }
    }
}
exit($failed ? 1 : 0);

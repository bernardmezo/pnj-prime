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
    $app['config']->set('queue.failed', ['driver' => 'database-uuids', 'database' => 'deadline-isolated', 'table' => 'failed_jobs']);
    $app['config']->set('mail.default', 'array');
    $app['config']->set('mail.mailers.array', ['transport' => 'array']);
    $app['config']->set('mail.from', ['address' => 'sender@example.invalid', 'name' => 'Test']);
    return $app;
}

$mode = $argv[1] ?? 'parent';
$schema = $argv[2] ?? '';
$uuid = '12345678-1234-4234-8234-123456789abc';
if ($mode === 'invoices:retry-reminder') {
    try {
        $schema = $argv[3] ?? '';
        $app = probeApp($schema);
        $input = new Symfony\Component\Console\Input\ArgvInput(array_slice($argv, 0, 3));
        $status = $app->make(Illuminate\Contracts\Console\Kernel::class)->handle($input);
        exit($status);
    } catch (Throwable $e) { fwrite(STDERR, 'CLI FAIL '.get_class($e).' '.$e->getMessage()."\n"); exit(1); }
}
if ($mode === 'worker') {
    try {
        $app = probeApp($schema);
        $transport = new class extends Symfony\Component\Mailer\Transport\AbstractTransport {
            public array $messages = [];
            protected function doSend(Symfony\Component\Mailer\SentMessage $message): void { $this->messages[] = $message; }
            public function __toString(): string { return 'array'; }
        };
        $app['mail.manager']->extend('array', static fn () => $transport);
        $errors = 0; $processed = 0;
        $app['events']->listen(Illuminate\Queue\Events\JobExceptionOccurred::class, static function ($event) use (&$errors): void { $errors++; fwrite(STDERR, 'JOB FAIL '.$event->exception->getMessage()."\n"); });
        $app['events']->listen(Illuminate\Queue\Events\JobProcessed::class, static function () use (&$processed): void { $processed++; });
        $app['queue.worker']->runNextJob('database', 'deadline-test', new WorkerOptions(sleep: 0, maxTries: 1));
        $expected = (int) ($argv[3] ?? -1);
        if ($errors !== 0 || $processed !== 1 || count($transport->messages) !== $expected) { throw new RuntimeException('Worker errors='.$errors.' processed='.$processed.' mail='.count($transport->messages)); }
        if ($expected === 1) {
            $message = $transport->messages[0]->getOriginalMessage();
            if ($message->getSubject() !== 'Pengingat pembayaran invoice TEST' || $message->getTo()[0]->getAddress() !== 'fixture@example.invalid') { throw new RuntimeException('Unexpected mail contents'); }
        }
        echo "PASS worker processed=$processed errors=$errors array_mail=$expected\n"; exit(0);
    } catch (Throwable $e) { fwrite(STDERR, 'WORKER FAIL '.get_class($e).' '.$e->getMessage()."\n"); exit(1); }
}
if ($mode !== 'parent') { fwrite(STDERR, "Unknown mode\n"); exit(1); }
$schema = 'pnj_deadline_'.bin2hex(random_bytes(16)); $created = false; $failed = false; $pdo = null;
try {
    $pdo = probePdo(); $pdo->exec('CREATE SCHEMA "'.$schema.'"'); $created = true;
    $pdo->exec('SET search_path TO "'.$schema.'"'); Guard::assertSafe($pdo, $schema);
    $pdo->exec("CREATE TABLE users (id bigint primary key, name text, email text); CREATE TABLE pengajuan (id bigint primary key, buyer_id bigint, status text); CREATE TABLE invoices (id bigint primary key, pengajuan_id bigint, order_id bigint, invoice_number text, status text, bank_snapshot jsonb, manual_deadline_cohort boolean, due_at timestamp, reminded_at timestamp, created_at timestamp, updated_at timestamp); CREATE TABLE payments (id bigserial primary key, request_id bigint, status text); CREATE TABLE payment_proofs (id bigserial primary key, order_id bigint); CREATE TABLE jobs (id bigserial primary key, queue text, payload text, attempts smallint, reserved_at integer, available_at integer, created_at integer); CREATE TABLE failed_jobs (uuid text primary key, connection text, queue text, payload text)");
    $pdo->exec("INSERT INTO users VALUES (7,'Fixture','fixture@example.invalid'); INSERT INTO pengajuan VALUES (1,7,'Menunggu Pembayaran'); INSERT INTO invoices(id,pengajuan_id,order_id,invoice_number,status,bank_snapshot,manual_deadline_cohort,due_at) VALUES (9,1,1,'TEST','issued','{\"bank\":\"test\"}',true,now() + interval '1 hour')");
    $due = gmdate('Y-m-d H:i:s', time() + 3600);
    $pdo->prepare('UPDATE invoices SET due_at=? WHERE id=9')->execute([$due]);
    $buyer = new User; $buyer->id = 7; $invoice = new Invoice; $invoice->setDateFormat('Y-m-d H:i:s'); $invoice->setRawAttributes(['id'=>9,'due_at'=>$due]);
    $notification = new ManualInvoiceReminder($invoice); $notification->id = $uuid; $notification->beforeCommit();
    $job = new SendQueuedNotifications($buyer, $notification, ['mail']);
    $payload = json_encode(['displayName'=>ManualInvoiceReminder::class,'job'=>'Illuminate\\Queue\\CallQueuedHandler@call','data'=>['commandName'=>SendQueuedNotifications::class,'command'=>serialize($job)]], JSON_THROW_ON_ERROR);
    $run = static function (string $mode, string $expected = '') use ($schema, $uuid): void {
        $arguments = $mode === 'cli' ? [PHP_BINARY, __FILE__, 'invoices:retry-reminder', $uuid, $schema] : [PHP_BINARY, __FILE__, $mode, $schema, $expected];
        $proc = proc_open($arguments, [['pipe','r'],['pipe','w'],['pipe','w']], $pipes);
        if (! is_resource($proc)) { throw new RuntimeException('Child launch failed'); }
        fclose($pipes[0]); $out = stream_get_contents($pipes[1]); $err = stream_get_contents($pipes[2]); fclose($pipes[1]); fclose($pipes[2]); $exit = proc_close($proc);
        if ($exit !== 0 || $err !== '') { throw new RuntimeException('Child failed '.json_encode([$mode,$exit,$out,$err])); }
        echo $out;
    };
    foreach (['eligible', 'proof', 'deadline'] as $case) {
        $pdo->exec('DELETE FROM payment_proofs');
        $pdo->prepare('UPDATE invoices SET due_at=? WHERE id=9')->execute([$due]);
        $pdo->prepare('INSERT INTO failed_jobs VALUES (?, ?, ?, ?)')->execute([$uuid, 'database', 'deadline-test', $payload]);
        $run('cli');
        if ((int) $pdo->query('SELECT count(*) FROM failed_jobs')->fetchColumn() !== 0 || (int) $pdo->query('SELECT count(*) FROM jobs')->fetchColumn() !== 1 || $pdo->query('SELECT payload FROM jobs')->fetchColumn() !== $payload) { throw new RuntimeException('CLI did not preserve and retry failed job'); }
        if ($case === 'proof') { $pdo->exec('INSERT INTO payment_proofs(order_id) VALUES (1)'); }
        if ($case === 'deadline') { $pdo->exec("UPDATE invoices SET due_at = due_at + interval '1 minute' WHERE id=9"); }
        $run('worker', $case === 'eligible' ? '1' : '0');
        if ((int) $pdo->query('SELECT count(*) FROM jobs')->fetchColumn() !== 0) { throw new RuntimeException('Worker did not delete job'); }
        echo "PASS $case actual CLI retry and mail eligibility\n";
    }
} catch (Throwable $e) { $failed=true; fwrite(STDERR, 'FAIL '.get_class($e).' '.$e->getMessage()."\n"); }
finally {
    if ($created && $pdo instanceof PDO) {
        try { Guard::assertSafe($pdo,$schema); $pdo->exec('DROP SCHEMA "'.$schema.'" CASCADE'); $s=$pdo->prepare('SELECT EXISTS (SELECT 1 FROM pg_namespace WHERE nspname=?)'); $s->execute([$schema]); if ($s->fetchColumn() !== false) { throw new RuntimeException('Schema remains'); } echo "PASS isolated schema removed\n"; }
        catch (Throwable $e) { $failed=true; fwrite(STDERR,'CLEANUP FAIL '.$e->getMessage()."\n"); }
    }
}
exit($failed ? 1 : 0);


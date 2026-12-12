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
    $app['config']->set('queue.default', 'database');
    $app['config']->set('queue.connections.database', ['driver' => 'database', 'connection' => 'deadline-isolated', 'table' => 'jobs', 'queue' => 'deadline-test', 'retry_after' => 90, 'after_commit' => false]);
    $app['config']->set('queue.failed.driver', 'null');
    $app['config']->set('mail.default', 'array');
    $app['config']->set('mail.mailers.array', ['transport' => 'array']);
    $app['config']->set('mail.from', ['address' => 'test@example.invalid', 'name' => 'Test']);
    $app['config']->set('manual_deadlines.enabled', true);
    return $app;
}

if (($argv[1] ?? '') === 'worker') {
    try {
        $app = application($argv[2] ?? '');
        $errors = 0;
        $app['events']->listen(Illuminate\Queue\Events\JobExceptionOccurred::class, static function () use (&$errors): void { $errors++; });
        $app['queue.worker']->runNextJob('database', 'deadline-test', new WorkerOptions(sleep: 0, maxTries: 1));
        if ($errors !== 0) { throw new RuntimeException('Queue job raised an exception'); }
        $sent = count($app['mail.manager']->mailer()->getSymfonyTransport()->messages());
        echo "WORKER processed one job; array mail count=$sent\n";
        exit(0);
    } catch (Throwable $e) {
        fwrite(STDERR, 'WORKER FAIL '.get_class($e).': '.$e->getMessage()."\n");
        exit(1);
    }
}

$pdo = null;
$created = false;
$failed = false;
$schema = 'pnj_deadline_'.bin2hex(random_bytes(16));
try {
    $pdo = new PDO('pgsql:host=127.0.0.1;port=5432;dbname=pnj_prime_test', 'pnj_deadline_test', null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    Guard::assertCanCreateSchema($pdo);
    $pdo->exec('CREATE SCHEMA "'.$schema.'"');
    $created = true;
    $pdo->exec('SET search_path TO "'.$schema.'"');
    Guard::assertSafe($pdo, $schema);
    $pdo->exec("CREATE TABLE users (id bigserial primary key, name text, email text); CREATE TABLE pengajuan (id bigserial primary key, buyer_id bigint, status text); CREATE TABLE invoices (id bigserial primary key, pengajuan_id bigint, order_id bigint, invoice_number text, status text, bank_snapshot jsonb, manual_deadline_cohort boolean, due_at timestamp, reminded_at timestamp, created_at timestamp, updated_at timestamp); CREATE TABLE payments (id bigserial primary key, pengajuan_id bigint); CREATE TABLE payment_proofs (id bigserial primary key, order_id bigint); CREATE TABLE jobs (id bigserial primary key, queue varchar(255), payload text, attempts smallint, reserved_at integer, available_at integer, created_at integer); CREATE TABLE notifications (id uuid primary key, type text, notifiable_type text, notifiable_id bigint, data text, read_at timestamp null, created_at timestamp null, updated_at timestamp null)");
    $pdo->exec("INSERT INTO users(id,name,email) VALUES(1,'Test','test@example.invalid'); INSERT INTO pengajuan(id,buyer_id,status) VALUES(1,1,'Menunggu Pembayaran'); INSERT INTO invoices(id,pengajuan_id,order_id,invoice_number,status,bank_snapshot,manual_deadline_cohort,due_at) VALUES(1,1,1,'TEST-1','issued','{\"bank\":\"test\"}',true,now() + interval '1 hour')");
    $pdo->exec('ALTER TABLE payments RENAME COLUMN pengajuan_id TO request_id; ALTER TABLE payments ADD COLUMN status text');
    $app = application($schema);
    DB::table('invoices')->where('id', 1)->update(['due_at' => now()->addHour()->format('Y-m-d H:i:s')]);
    $run = static function () use ($app): void {
        $exit = $app[Illuminate\Contracts\Console\Kernel::class]->call('invoices:process-deadlines');
        if ($exit !== 0) { throw new RuntimeException('Deadline command failed'); }
    };
    $count = static fn (string $table): int => (int) DB::table($table)->count();
    $work = static function () use ($schema): void {
        $p = proc_open([PHP_BINARY, __FILE__, 'worker', $schema], [['pipe','r'],['pipe','w'],['pipe','w']], $pipes);
        if (! is_resource($p)) { throw new RuntimeException('Worker launch failed'); }
        fclose($pipes[0]); $out = stream_get_contents($pipes[1]); $err = stream_get_contents($pipes[2]); fclose($pipes[1]); fclose($pipes[2]); $exit = proc_close($p);
        if ($exit !== 0 || $err !== '') { throw new RuntimeException('Worker exit='.$exit.' '.$out.' '.$err); }
        echo $out;
    };
    // The second actual INSERT fails only after the first job is visible in the transaction.
    $pdo->exec(<<<'SQL'
        CREATE FUNCTION fail_second_job() RETURNS trigger LANGUAGE plpgsql AS $$
        BEGIN
            IF (SELECT count(*) FROM jobs) = 1 THEN
                RAISE EXCEPTION 'injected second channel failure after first job';
            END IF;
            RETURN NEW;
        END $$;
        CREATE TRIGGER fail_second_job BEFORE INSERT ON jobs FOR EACH ROW EXECUTE FUNCTION fail_second_job();
        SQL);
    $exit = $app[Illuminate\Contracts\Console\Kernel::class]->call('invoices:process-deadlines');
    if ($exit !== 1) {
        throw new RuntimeException('Expected failure exit after second channel insert failed; got '.$exit);
    }
    if ($count('jobs') !== 0 || DB::table('invoices')->value('reminded_at') !== null || $count('notifications') !== 0) {
        throw new RuntimeException('Failed enqueue did not roll back jobs, marker, and notifications');
    }
    echo "PASS: second channel failed after first insert; persisted jobs=0 reminder=null notifications=0.\n";
    $pdo->exec('DROP TRIGGER fail_second_job ON jobs; DROP FUNCTION fail_second_job()');
    $run();
    if ($count('jobs') !== 2 || ! DB::table('invoices')->value('reminded_at')) { throw new RuntimeException('Enqueue assertion failed: jobs='.$count('jobs').' reminder='.(DB::table('invoices')->value('reminded_at') ? 'yes' : 'no').' app_now='.now()->format('Y-m-d H:i:s').' due='.DB::table('invoices')->value('due_at')); }
    echo "PASS: retry persisted jobs=2 reminder=set.\n";
    $run();
    if ($count('jobs') !== 2) { throw new RuntimeException('Duplicate enqueue'); }
    echo "PASS: actual deadline command enqueued two channels atomically and repeat did not duplicate.\n";
    $work(); $work();
    if ($count('jobs') !== 0 || $count('notifications') !== 1) { throw new RuntimeException('Eligible worker delivery assertion failed'); }
    echo "PASS: real worker consumed both channels; database notification persisted (array mail only).\n";
    Invoice::findOrFail(1)->update(['due_at' => now()->addMinutes(90)]);
    $run();
    if ($count('jobs') !== 2) { throw new RuntimeException('Extended deadline did not enqueue'); }
    DB::table('payment_proofs')->insert(['order_id' => 1]);
    $work(); $work();
    if ($count('jobs') !== 0 || $count('notifications') !== 1) { throw new RuntimeException('Proof suppression assertion failed'); }
    echo "PASS: queued reminder suppressed by proof on real worker.\n";
    DB::table('payment_proofs')->delete();
    Invoice::findOrFail(1)->update(['due_at' => now()->addMinutes(60)]);
    $run();
    Invoice::findOrFail(1)->update(['due_at' => now()->addMinutes(90)]);
    $work(); $work();
    if ($count('jobs') !== 0 || $count('notifications') !== 1) { throw new RuntimeException('Stale deadline suppression failed'); }
    $run();
    if ($count('jobs') !== 2) { throw new RuntimeException('Fresh extended deadline enqueue failed'); }
    $work(); $work();
    if ($count('jobs') !== 0 || $count('notifications') !== 2) { throw new RuntimeException('Fresh extended deadline delivery failed'); }
    echo "PASS: changed deadline suppressed stale jobs and fresh deadline generated a new notification.\n";
} catch (Throwable $e) {
    $failed = true;
    fwrite(STDERR, 'FAIL '.get_class($e).': '.$e->getMessage()."\n");
} finally {
    if ($created && $pdo instanceof PDO) {
        try {
            Guard::assertSafe($pdo, $schema);
            $pdo->exec('DROP SCHEMA "'.$schema.'" CASCADE');
            $q = $pdo->prepare('SELECT EXISTS (SELECT 1 FROM pg_namespace WHERE nspname=?)'); $q->execute([$schema]);
            if ($q->fetchColumn() !== false) { throw new RuntimeException('Schema still exists'); }
            echo "PASS: isolated schema removed.\n";
        } catch (Throwable $e) { $failed = true; fwrite(STDERR, 'CLEANUP FAIL '.$e->getMessage()."\n"); }
    }
}
exit($failed ? 1 : 0);

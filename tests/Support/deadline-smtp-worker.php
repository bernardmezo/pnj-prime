<?php

declare(strict_types=1);

require __DIR__.'/../../vendor/autoload.php';
require __DIR__.'/DeadlinePostgresIdentity.php';
require __DIR__.'/DeadlinePostgresPdoGuard.php';
require __DIR__.'/DeadlineRestrictedDatabaseManager.php';
require __DIR__.'/SmtpEnvelopeRecipientGuard.php';
require __DIR__.'/SmtpGuardTransportListener.php';

use Tests\Support\DeadlinePostgresPdoGuard as Guard;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransportFactory;
use Symfony\Component\Mailer\Transport\Dsn;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mailer\Envelope;

function guardedApp(string $schema): object
{
    if (! preg_match('/\Apnj_deadline_[a-f0-9]{32}\z/D', $schema)) { throw new RuntimeException('Invalid schema'); }
    $app = require __DIR__.'/../../bootstrap/app.php';
    $pdo = new PDO('pgsql:host=127.0.0.1;port=5432;dbname=pnj_prime_test', 'pnj_deadline_test', null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $pdo->exec('SET search_path TO "'.$schema.'"');
    Guard::assertSafe($pdo, $schema);
    $db = new Illuminate\Database\PostgresConnection($pdo, 'pnj_prime_test', '', ['name' => 'deadline-isolated']);
    $db->setReconnector(static function (): void { throw new RuntimeException('Reconnect forbidden'); });
    $app->register(Illuminate\Database\DatabaseServiceProvider::class);
    $manager = new Tests\Support\DeadlineRestrictedDatabaseManager($app, $db, $schema);
    $app->instance('db', $manager);
    $app->beforeBootstrapping(Illuminate\Foundation\Bootstrap\BootProviders::class, static function ($app) use ($manager): void {
        if ($app['db'] !== $manager) { throw new RuntimeException('Database guard replaced'); }
    });
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    if ($app['db'] !== $manager || $manager->connection()->getPdo() !== $pdo) { throw new RuntimeException('Unexpected database'); }
    Guard::assertSafe($pdo, $schema);
    $app['config']->set('queue.default', 'database');
    $app['config']->set('queue.connections.database', ['driver' => 'database', 'connection' => 'deadline-isolated', 'table' => 'jobs', 'queue' => 'deadline-test', 'retry_after' => 90, 'after_commit' => false]);
    $app['config']->set('queue.failed.driver', 'null');
    $app['config']->set('manual_deadlines.enabled', true);
    return $app;
}

function installGuardedSmtp(object $app): void
{
    $c = $app['config']->get('mail.mailers.smtp');
    if (! is_array($c) || ($c['transport'] ?? null) !== 'smtp' || empty($c['host']) || empty($c['port']) || empty($app['config']->get('mail.from.address'))) { throw new RuntimeException('SMTP configuration incomplete'); }
    $dispatcher = new EventDispatcher();
    $accepted = 0;
    $dispatcher->addListener(Symfony\Component\Mailer\Event\SentMessageEvent::class, static function () use (&$accepted): void { $accepted++; });
    $app->instance('deadline.smtp.accepted', static function () use (&$accepted): int { return $accepted; });
    Tests\Support\SmtpGuardTransportListener::attach($dispatcher);
    $scheme = $c['scheme'] ?? (($c['port'] == 465) ? 'smtps' : 'smtp');
    $transport = (new EsmtpTransportFactory($dispatcher))->create(new Dsn($scheme, $c['host'], $c['username'] ?? null, $c['password'] ?? null, (int) $c['port'], $c));
    if (isset($c['timeout'])) { $transport->getStream()->setTimeout($c['timeout']); }
    $test = (new Email())->from('guard@example.invalid')->to('muhammadirzaldi@gmail.com')->subject('guard')->text('guard');
    try {
        $transport->send($test, new Envelope(new Address('guard@example.invalid'), [new Address('blocked@example.invalid')]));
        throw new RuntimeException('Unapproved envelope was not blocked');
    } catch (RuntimeException $e) {
        if ($e->getMessage() !== 'SMTP envelope recipient is not approved.') { throw $e; }
    }
    echo "PASS actual SMTP transport rejected unapproved envelope before network\n";
    $app['mail.manager']->extend('deadline-guarded', static fn () => $transport);
    $app['config']->set('mail.mailers.deadline-guarded', ['transport' => 'deadline-guarded']);
    $app['config']->set('mail.default', 'deadline-guarded');
    if ($app['mail.manager']->mailer()->getSymfonyTransport() !== $transport) { throw new RuntimeException('SMTP transport mismatch'); }
}

if (($argv[1] ?? '') === 'worker') {
    try {
        $app = guardedApp($argv[2] ?? '');
        installGuardedSmtp($app);
        $errors = 0;
        $app['events']->listen(Illuminate\Queue\Events\JobExceptionOccurred::class, static function () use (&$errors): void { $errors++; });
        $app['queue.worker']->runNextJob('database', 'deadline-test', new Illuminate\Queue\WorkerOptions(sleep: 0, maxTries: 1));
        if ($errors) { throw new RuntimeException('Worker job exception'); }
        echo 'PASS worker consumed one job; smtp_sent_events='.($app['deadline.smtp.accepted'])()."\n";
        exit(0);
    } catch (Throwable $e) { fwrite(STDERR, 'WORKER FAIL '.get_class($e).' at '.basename($e->getFile()).':'.$e->getLine()."\n"); exit(1); }
}

$schema = 'pnj_deadline_'.bin2hex(random_bytes(16));
$pdo = null; $created = false; $failed = false;
try {
    $pdo = new PDO('pgsql:host=127.0.0.1;port=5432;dbname=pnj_prime_test', 'pnj_deadline_test', null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    Guard::assertCanCreateSchema($pdo);
    $pdo->exec('CREATE SCHEMA "'.$schema.'"'); $created = true;
    $pdo->exec('SET search_path TO "'.$schema.'"'); Guard::assertSafe($pdo, $schema);
    $pdo->exec("CREATE TABLE users (id bigserial primary key, name text, email text); CREATE TABLE pengajuan (id bigserial primary key, buyer_id bigint, status text); CREATE TABLE invoices (id bigserial primary key, pengajuan_id bigint, order_id bigint, invoice_number text, status text, bank_snapshot jsonb, manual_deadline_cohort boolean, due_at timestamp, reminded_at timestamp, created_at timestamp, updated_at timestamp); CREATE TABLE payments (id bigserial primary key, request_id bigint); CREATE TABLE payment_proofs (id bigserial primary key, order_id bigint); CREATE TABLE jobs (id bigserial primary key, queue varchar(255), payload text, attempts smallint, reserved_at integer, available_at integer, created_at integer); CREATE TABLE notifications (id uuid primary key, type text, notifiable_type text, notifiable_id bigint, data text, read_at timestamp null, created_at timestamp null, updated_at timestamp null)");
    $pdo->exec("INSERT INTO users(id,name,email) VALUES(1,'Test','muhammadirzaldi@gmail.com'); INSERT INTO pengajuan(id,buyer_id,status) VALUES(1,1,'Menunggu Pembayaran'); INSERT INTO invoices(id,pengajuan_id,order_id,invoice_number,status,bank_snapshot,manual_deadline_cohort,due_at) VALUES(1,1,1,'TEST-SMTP','issued','{\"bank\":\"test\"}',true,now() + interval '1 hour')");
    $app = guardedApp($schema);
    Illuminate\Support\Facades\DB::table('invoices')->where('id', 1)->update(['due_at' => now()->addHour()->format('Y-m-d H:i:s')]);
    if ($app[Illuminate\Contracts\Console\Kernel::class]->call('invoices:process-deadlines') !== 0 || Illuminate\Support\Facades\DB::table('jobs')->count() !== 2) { throw new RuntimeException('Enqueue failed'); }
    echo "PASS deadline command enqueued two notification jobs\n";
    $sentEvents = 0;
    for ($i = 0; $i < 2; $i++) {
        $p = proc_open([PHP_BINARY, __FILE__, 'worker', $schema], [['pipe','r'],['pipe','w'],['pipe','w']], $pipes);
        if (! is_resource($p)) { throw new RuntimeException('Worker launch failed'); }
        fclose($pipes[0]); $out=stream_get_contents($pipes[1]); $err=stream_get_contents($pipes[2]); fclose($pipes[1]); fclose($pipes[2]); $exit=proc_close($p);
        echo $out; if ($exit !== 0 || $err !== '' || ! preg_match('/smtp_sent_events=(\d+)/', $out, $match)) { throw new RuntimeException('Worker failed: '.$err); }
        $sentEvents += (int) $match[1];
    }
    if ($sentEvents !== 1 || Illuminate\Support\Facades\DB::table('jobs')->count() !== 0 || Illuminate\Support\Facades\DB::table('notifications')->count() !== 1) { throw new RuntimeException('Worker results mismatch'); }
    echo "PASS queued reminder processed; SMTP accepted and database notification persisted\n";
} catch (Throwable $e) { $failed = true; fwrite(STDERR, 'FAIL '.get_class($e).' '.$e->getMessage()."\n"); }
finally {
    if ($created && $pdo instanceof PDO) {
        try { Guard::assertSafe($pdo, $schema); $pdo->exec('DROP SCHEMA "'.$schema.'" CASCADE'); $q=$pdo->prepare('SELECT EXISTS (SELECT 1 FROM pg_namespace WHERE nspname=?)'); $q->execute([$schema]); if ($q->fetchColumn() !== false) { throw new RuntimeException('Schema remains'); } echo "PASS isolated schema removed: $schema\n"; }
        catch (Throwable $e) { $failed=true; fwrite(STDERR, 'CLEANUP FAIL '.get_class($e)."\n"); }
    }
}
exit($failed ? 1 : 0);

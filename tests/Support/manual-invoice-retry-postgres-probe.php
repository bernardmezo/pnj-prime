<?php

declare(strict_types=1);

require dirname(__DIR__, 2).'/vendor/autoload.php';
require __DIR__.'/DeadlinePostgresIdentity.php';
require __DIR__.'/DeadlinePostgresPdoGuard.php';

use App\Models\Invoice;
use App\Models\User;
use App\Notifications\ManualInvoiceReminder;
use App\Support\ManualInvoiceReminderRetry;
use Illuminate\Database\PostgresConnection;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Queue\DatabaseQueue;
use Tests\Support\DeadlinePostgresPdoGuard;

$pdo = null;
try {
    $pdo = new PDO('pgsql:host=127.0.0.1;port=5432;dbname=pnj_prime_test', 'pnj_deadline_test', null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    DeadlinePostgresPdoGuard::assertCanCreateSchema($pdo);
    $schema = 'pnj_deadline_'.bin2hex(random_bytes(16));
    $db = new PostgresConnection($pdo, 'pnj_prime_test', '', ['name' => 'deadline-probe', 'driver' => 'pgsql']);
    $db->setReconnector(static function (): never { throw new RuntimeException('Reconnect forbidden.'); });
    $db->beginTransaction();
    $pdo->exec('CREATE SCHEMA "'.$schema.'"');
    $pdo->exec('SET LOCAL search_path TO "'.$schema.'"');
    DeadlinePostgresPdoGuard::assertSafe($pdo, $schema);
    if ($db->getPdo() !== $pdo || $db->getReadPdo() !== $pdo) { throw new RuntimeException('Unexpected PDO.'); }
    $db->statement('CREATE TABLE failed_jobs (uuid text PRIMARY KEY, connection text NOT NULL, queue text NOT NULL, payload text NOT NULL)');
    $db->statement('CREATE TABLE jobs (id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY, queue text NOT NULL, payload text NOT NULL, attempts smallint NOT NULL, reserved_at integer, available_at integer NOT NULL, created_at integer NOT NULL)');
    $buyer = new User; $buyer->id = 7;
    $invoice = new Invoice; $invoice->setDateFormat('Y-m-d H:i:s'); $invoice->setRawAttributes(['id' => 9, 'due_at' => '2030-01-01 12:00:00']);
    $notification = new ManualInvoiceReminder($invoice); $notification->id = '12345678-1234-4234-8234-123456789abc'; $notification->beforeCommit();
    $job = new SendQueuedNotifications($buyer, $notification, ['mail']);
    $payload = json_encode(['displayName' => ManualInvoiceReminder::class, 'job' => 'Illuminate\\Queue\\CallQueuedHandler@call', 'data' => ['commandName' => SendQueuedNotifications::class, 'command' => serialize($job)]], JSON_THROW_ON_ERROR);
    $uuid = '12345678-1234-4234-8234-123456789abc';
    $db->table('failed_jobs')->insert(['uuid' => $uuid, 'connection' => 'database', 'queue' => 'default', 'payload' => $payload]);
    $queue = new DatabaseQueue($db, 'jobs');
    $retry = new ManualInvoiceReminderRetry;
    $retry->retry($db, $queue, 'database', 'failed_jobs', $uuid);
    if ($db->table('failed_jobs')->count() !== 0 || $db->table('jobs')->count() !== 1 || $db->table('jobs')->value('payload') !== $payload) { throw new RuntimeException('Retry did not preserve payload.'); }
    try { $retry->retry($db, $queue, 'database', 'failed_jobs', $uuid); throw new RuntimeException('Duplicate retry succeeded.'); } catch (RuntimeException $e) { if ($e->getMessage() === 'Duplicate retry succeeded.') { throw $e; } }
    if ($db->table('jobs')->count() !== 1) { throw new RuntimeException('Duplicate queued.'); }
    $uuid2 = '22345678-1234-4234-8234-123456789abc';
    $db->table('failed_jobs')->insert(['uuid' => $uuid2, 'connection' => 'database', 'queue' => 'default', 'payload' => $payload]);
    $brokenQueue = new class($db, 'jobs') extends DatabaseQueue {
        public function pushRaw($payload, $queue = null, array $options = [])
        {
            parent::pushRaw($payload, $queue, $options);
            throw new RuntimeException('Injected queue failure');
        }
    };
    try { $retry->retry($db, $brokenQueue, 'database', 'failed_jobs', $uuid2); throw new RuntimeException('Failure injection did not fail.'); } catch (RuntimeException $e) { if ($e->getMessage() !== 'Injected queue failure') { throw $e; } }
    if ($db->table('jobs')->count() !== 1 || $db->table('failed_jobs')->where('uuid', $uuid2)->count() !== 1) { throw new RuntimeException('Failure was not rolled back.'); }
    $pdo->rollBack();
    if ((bool) $pdo->query('SELECT EXISTS (SELECT 1 FROM pg_namespace WHERE nspname = '.$pdo->quote($schema).')')->fetchColumn()) { throw new RuntimeException('Schema remains.'); }
    echo "PASS: guarded PostgreSQL retry preserves payload; repeated UUID rejected; schema rolled back.\n";
} catch (Throwable $e) {
    if ($pdo instanceof PDO && $pdo->inTransaction()) { $pdo->rollBack(); }
    fwrite(STDERR, 'FAIL: '.get_class($e).' code='.$e->getCode().' '.$e->getMessage()."\n");
    exit(1);
}

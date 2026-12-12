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


$schema = 'pnj_deadline_'.bin2hex(random_bytes(16));
$created = false; $failed = false; $pdo = null;
try {
    $pdo = new PDO('pgsql:host=127.0.0.1;port=5432;dbname=pnj_prime_test', 'pnj_deadline_test', null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    Guard::assertCanCreateSchema($pdo);
    $pdo->exec('CREATE SCHEMA "'.$schema.'"'); $created = true;
    $pdo->exec('SET search_path TO "'.$schema.'"'); Guard::assertSafe($pdo, $schema);
    $pdo->exec("CREATE TABLE users (id bigint primary key, name text, email text); CREATE TABLE pengajuan (id bigint primary key, buyer_id bigint, product_id bigint, tipe text, status text, history jsonb, catatan_peninjau text, created_at timestamp, updated_at timestamp); CREATE TABLE orders (id bigint primary key, pengajuan_id bigint, total bigint, status text, deleted_at timestamp, created_at timestamp, updated_at timestamp); CREATE TABLE invoices (id bigint primary key, pengajuan_id bigint, order_id bigint, invoice_number text, status text, bank_snapshot jsonb, total bigint, manual_deadline_cohort boolean, due_at timestamp, reminded_at timestamp, created_at timestamp, updated_at timestamp); CREATE TABLE payments (id bigserial primary key, request_id bigint, order_id text, gross_amount bigint, status text, payment_type text, transaction_id text, raw_response jsonb, paid_at timestamp, created_at timestamp, updated_at timestamp); CREATE TABLE payment_proofs (id bigserial primary key, order_id bigint, file_path text, file_name text, mime_type text, notes text, verification_status text, created_at timestamp, updated_at timestamp); CREATE TABLE audit_logs (id bigserial primary key, user_id bigint, action text, entity_type text, entity_id bigint, old_values jsonb, new_values jsonb, ip_address text, created_at timestamp, updated_at timestamp); CREATE TABLE room_bookings (id bigserial primary key, pengajuan_id bigint, status text, released_at timestamp, updated_at timestamp); CREATE TABLE order_items (id bigserial primary key, order_id bigint); CREATE TABLE products (id bigint primary key)");
    $pdo->exec('ALTER TABLE orders ADD COLUMN confirmed_at timestamp; CREATE TABLE jobs (id bigserial primary key, queue text, payload text, attempts smallint, reserved_at integer, available_at integer, created_at integer)');
    $pdo->exec("INSERT INTO users VALUES (1,'Fixture','fixture@example.invalid'); INSERT INTO pengajuan(id,buyer_id,tipe,status,history) VALUES (1,1,'jasa','Menunggu Pembayaran','[]'); INSERT INTO orders(id,pengajuan_id,total,status) VALUES(1,1,10000,'menunggu_pembayaran'); INSERT INTO invoices(id,pengajuan_id,order_id,invoice_number,status,bank_snapshot,total,manual_deadline_cohort,due_at) VALUES(1,1,1,'TEST','issued','{\"id\":1}',10000,true,'2030-01-01 12:00:00')");
    $app = application($schema);
    Illuminate\Support\Carbon::setTestNow(Illuminate\Support\Carbon::parse('2030-01-01 12:00:00'));
    foreach (['failed', 'expired', 'pending', 'paid', 'refunded', 'unknown'] as $status) {
        $pdo->exec("DELETE FROM payments; DELETE FROM audit_logs; UPDATE pengajuan SET status='Menunggu Pembayaran',history='[]',catatan_peninjau=NULL; UPDATE orders SET status='menunggu_pembayaran'; UPDATE invoices SET status='issued',reminded_at=NULL");
        $statement = $pdo->prepare("INSERT INTO payments(request_id,order_id,gross_amount,status) VALUES(1,'TEST-GATEWAY',10000,?)"); $statement->execute([$status]);
        $exit = $app[Illuminate\Contracts\Console\Kernel::class]->call('invoices:process-deadlines');
        if ($exit !== 0) { throw new RuntimeException('Deadline command failed'); }
        $before = $pdo->query('SELECT p.status request_status, o.status order_status, i.status invoice_status FROM pengajuan p JOIN orders o ON o.pengajuan_id=p.id JOIN invoices i ON i.pengajuan_id=p.id')->fetch(PDO::FETCH_ASSOC);
        if ($before !== ['request_status'=>'Menunggu Pembayaran','order_status'=>'menunggu_pembayaran','invoice_status'=>'issued']) { throw new RuntimeException('Gateway attempt not excluded: '.$status); }
        if (! in_array($status, ['failed', 'expired'], true)) { echo 'PASS excluded '.$status."\n"; continue; }
        $payment = App\Models\Payment::where('order_id', 'TEST-GATEWAY')->firstOrFail();
        $response = ['order_id'=>'TEST-GATEWAY', 'gross_amount'=>'10000.00', 'transaction_status'=>'settlement'];
        $app->make(App\Services\SyncMidtransPayment::class)->handle($payment, $response);
        $after = $pdo->query('SELECT p.status request_status, o.status order_status, i.status invoice_status, pay.status payment_status FROM pengajuan p JOIN orders o ON o.pengajuan_id=p.id JOIN invoices i ON i.pengajuan_id=p.id JOIN payments pay ON pay.request_id=p.id')->fetch(PDO::FETCH_ASSOC);
        if ($after !== ['request_status'=>'Lunas','order_status'=>'lunas','invoice_status'=>'issued','payment_status'=>'paid']) { throw new RuntimeException('Unexpected outcome '.json_encode([$before,$after])); }
        echo 'OBSERVED '.$status.' deadline='.json_encode($before).' late_settlement='.json_encode($after)."\n";
    }
} catch (Throwable $e) { $failed = true; fwrite(STDERR, 'FAIL '.get_class($e).' '.$e->getMessage()."\n"); }
finally {
    if ($created && $pdo instanceof PDO) {
        try { Guard::assertSafe($pdo, $schema); $pdo->exec('DROP SCHEMA "'.$schema.'" CASCADE'); $s=$pdo->prepare('SELECT EXISTS (SELECT 1 FROM pg_namespace WHERE nspname=?)'); $s->execute([$schema]); if ($s->fetchColumn() !== false) { throw new RuntimeException('schema remains'); } echo "PASS isolated schema removed\n"; }
        catch (Throwable $e) { $failed=true; fwrite(STDERR, 'CLEANUP FAIL '.$e->getMessage()."\n"); }
    }
}
exit($failed ? 1 : 0);

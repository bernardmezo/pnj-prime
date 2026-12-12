<?php

declare(strict_types=1);

// Standalone application concurrency test. Never invokes migrations or dotenv.
require __DIR__.'/../../vendor/autoload.php';
require __DIR__.'/DeadlinePostgresIdentity.php';
require __DIR__.'/DeadlinePostgresPdoGuard.php';
require __DIR__.'/DeadlineRestrictedDatabaseManager.php';

use App\Models\Pengajuan;
use App\Models\User;
use App\Services\ManualPreorderPayment;
use Illuminate\Database\PostgresConnection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\DeadlinePostgresPdoGuard as Guard;
use Tests\Support\DeadlineRestrictedDatabaseManager;

function racePdo(string $schema): PDO
{
    if (! preg_match('/\Apnj_deadline_[a-f0-9]{32}\z/D', $schema)) {
        throw new RuntimeException('Invalid schema');
    }
    $pdo = new PDO('pgsql:host=127.0.0.1;port=5432;dbname=pnj_prime_test', 'pnj_deadline_test', null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $pdo->exec('SET search_path TO "'.$schema.'"');
    Guard::assertSafe($pdo, $schema);
    $pdo->exec("SET lock_timeout = '15s'");
    return $pdo;
}

function raceApp(string $schema, string $storage): object
{
    putenv('APP_CONFIG_CACHE=deadline-nonexistent-config-cache.php');
    $pdo = racePdo($schema);
    $app = require __DIR__.'/../../bootstrap/app.php';
    $app->loadEnvironmentFrom('deadline-nonexistent-env-file');
    $connection = new PostgresConnection($pdo, 'pnj_prime_test', '', ['name' => 'deadline-isolated']);
    $connection->setReconnector(static function (): void { throw new RuntimeException('Reconnect forbidden'); });
    $app->register(Illuminate\Database\DatabaseServiceProvider::class);
    $manager = new DeadlineRestrictedDatabaseManager($app, $connection, $schema);
    $app->instance('db', $manager);
    $app->beforeBootstrapping(Illuminate\Foundation\Bootstrap\BootProviders::class, static function ($app) use ($manager): void {
        if ($app['db'] !== $manager) { throw new RuntimeException('Database guard replaced before provider boot'); }
    });
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    if ($app['db'] !== $manager || $manager->connection()->getPdo() !== $pdo || $connection->getReadPdo() !== $pdo) { throw new RuntimeException('Unexpected database manager or PDO'); }
    Guard::assertSafe($manager->connection()->getPdo(), $schema);
    $app['config']->set('filesystems.disks.local', ['driver' => 'local', 'root' => $storage, 'throw' => true]);
    $app['config']->set('manual_deadlines.enabled', true);
    return $app;
}

function act(object $app, string $action, string $time, string $storage): string
{
    Carbon::setTestNow(Carbon::parse($time));
    if ($action === 'expiry') {
        $exit = $app[Illuminate\Contracts\Console\Kernel::class]->call('invoices:process-deadlines');
        if ($exit !== 0) { throw new RuntimeException('Command failed'); }
        return 'completed';
    }
    $file = $storage.'/upload.txt';
    file_put_contents($file, 'isolated proof fixture');
    try {
        $app->make(ManualPreorderPayment::class)->upload(Pengajuan::findOrFail(1), User::findOrFail(1), 1, new UploadedFile($file, 'proof.txt', 'text/plain', null, true));
        return 'uploaded';
    } catch (Illuminate\Validation\ValidationException $e) {
        return 'validation-rejected';
    } catch (Symfony\Component\HttpKernel\Exception\HttpException $e) {
        if ($e->getStatusCode() !== 422) { throw $e; }
        return 'status-rejected-422';
    }
}

if (($argv[1] ?? '') === 'child') {
    try {
        $app = raceApp($argv[2], $argv[5]);
        echo 'READY '.DB::selectOne('select pg_backend_pid() as pid')->pid."\n";
        flush();
        echo 'RESULT '.act($app, $argv[3], $argv[4], $argv[5])."\n";
        exit(0);
    } catch (Throwable $e) {
        fwrite(STDERR, 'CHILD FAIL '.get_class($e).' '.$e->getMessage()."\n");
        exit(1);
    }
}

$schema = 'pnj_deadline_'.bin2hex(random_bytes(16));
$storage = rtrim((string) getenv('TMPDIR'), '/\\').'/'.$schema;
$created = false;
$pdo = null;
$failed = false;
try {
    if (getenv('TMPDIR') === false || ! mkdir($storage, 0700)) { throw new RuntimeException('Scratch directory unavailable'); }
    $pdo = new PDO('pgsql:host=127.0.0.1;port=5432;dbname=pnj_prime_test', 'pnj_deadline_test', null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    Guard::assertCanCreateSchema($pdo);
    $pdo->exec('CREATE SCHEMA "'.$schema.'"');
    $created = true;
    $pdo->exec('SET search_path TO "'.$schema.'"');
    Guard::assertSafe($pdo, $schema);
    $pdo->exec("CREATE TABLE users (id bigint primary key, name text, email text); CREATE TABLE pengajuan (id bigint primary key, buyer_id bigint, product_id bigint, tipe text, status text, history jsonb, catatan_peninjau text, created_at timestamp, updated_at timestamp); CREATE TABLE orders (id bigint primary key, pengajuan_id bigint, total bigint, status text, deleted_at timestamp, created_at timestamp, updated_at timestamp); CREATE TABLE invoices (id bigint primary key, pengajuan_id bigint, order_id bigint, invoice_number text, status text, bank_snapshot jsonb, total bigint, manual_deadline_cohort boolean, due_at timestamp, reminded_at timestamp, created_at timestamp, updated_at timestamp); CREATE TABLE payments (id bigserial primary key, request_id bigint, status text); CREATE TABLE payment_proofs (id bigserial primary key, order_id bigint, file_path text, file_name text, mime_type text, notes text, verification_status text, created_at timestamp, updated_at timestamp); CREATE TABLE audit_logs (id bigserial primary key, user_id bigint, action text, entity_type text, entity_id bigint, old_values jsonb, new_values jsonb, ip_address text, created_at timestamp, updated_at timestamp); CREATE TABLE room_bookings (id bigserial primary key, pengajuan_id bigint, status text, released_at timestamp, updated_at timestamp); CREATE TABLE order_items (id bigserial primary key, order_id bigint); CREATE TABLE products (id bigint primary key)");
    $pdo->exec("INSERT INTO users VALUES (1,'Fixture','fixture@example.invalid'); INSERT INTO pengajuan(id,buyer_id,tipe,status,history) VALUES (1,1,'jasa','Menunggu Pembayaran','[]'); INSERT INTO orders(id,pengajuan_id,total,status) VALUES(1,1,10000,'menunggu_pembayaran'); INSERT INTO invoices(id,pengajuan_id,order_id,invoice_number,status,bank_snapshot,total,manual_deadline_cohort,due_at) VALUES(1,1,1,'TEST','issued','{\"id\":1}',10000,true,'2030-01-01 12:00:00')");
    $app = raceApp($schema, $storage);
    $db = DB::connection();
    $reset = static function () use ($pdo): void {
        $pdo->exec("DELETE FROM payment_proofs; DELETE FROM audit_logs; UPDATE pengajuan SET status='Menunggu Pembayaran',history='[]',catatan_peninjau=NULL; UPDATE orders SET status='menunggu_pembayaran'; UPDATE invoices SET status='issued',reminded_at=NULL");
    };
    foreach (['proof', 'expiry'] as $winner) {
        $reset();
        $db->beginTransaction();
        $db->select('SELECT id FROM pengajuan WHERE id=1 FOR UPDATE');
        $first = act($app, $winner, $winner === 'proof' ? '2030-01-01 11:59:59' : '2030-01-01 12:00:00', $storage);
        $loser = $winner === 'proof' ? 'expiry' : 'proof';
        $proc = proc_open([PHP_BINARY, __FILE__, 'child', $schema, $loser, '2030-01-01 12:00:00', $storage], [['pipe','r'],['pipe','w'],['pipe','w']], $pipes);
        if (! is_resource($proc)) { throw new RuntimeException('Child launch failed'); }
        fclose($pipes[0]);
        $line = fgets($pipes[1]);
        if (! preg_match('/^READY (\d+)$/', trim((string) $line), $m)) { throw new RuntimeException('Child not ready: '.$line.' '.stream_get_contents($pipes[2])); }
        $check = $pdo->prepare('SELECT :parent = ANY(pg_blocking_pids(:child))');
        $parent = (int) $db->selectOne('select pg_backend_pid() as pid')->pid;
        $blocked = false;
        for ($i=0; $i<100; $i++) { $check->execute(['parent'=>$parent, 'child'=>(int)$m[1]]); if ($check->fetchColumn() === true) { $blocked=true; break; } usleep(50000); }
        if (! $blocked) { throw new RuntimeException('No observed lock contention'); }
        $db->commit();
        $out = trim(stream_get_contents($pipes[1])); $err = stream_get_contents($pipes[2]); fclose($pipes[1]); fclose($pipes[2]); $exit = proc_close($proc);
        $row = $pdo->query('SELECT p.status AS request_status, o.status AS order_status, i.status AS invoice_status, (SELECT count(*) FROM payment_proofs) AS proofs FROM pengajuan p JOIN orders o ON o.pengajuan_id=p.id JOIN invoices i ON i.pengajuan_id=p.id WHERE p.id=1')->fetch(PDO::FETCH_ASSOC);
        $expected = $winner === 'proof' ? ['Menunggu Verifikasi Pembayaran','menunggu_verifikasi','issued',1,'RESULT completed'] : ['Dibatalkan','dibatalkan','cancelled',0,'RESULT status-rejected-422'];
        if ($exit !== 0 || $err !== '' || [$row['request_status'],$row['order_status'],$row['invoice_status'],(int)$row['proofs'],$out] !== $expected) { throw new RuntimeException('Outcome mismatch first='.$first.' child='.$out.' err='.$err.' row='.json_encode($row)); }
        echo 'PASS '.$winner.' first='.$first.' blocked=yes child='.$out.' persisted='.json_encode($row)."\n";
    }
    $reset();
    $result = act($app, 'proof', '2030-01-01 12:00:00', $storage);
    $count = (int) $pdo->query('SELECT count(*) FROM payment_proofs')->fetchColumn();
    if ($result !== 'validation-rejected' || $count !== 0) { throw new RuntimeException('Exact deadline upload assertion failed'); }
    $result2 = act($app, 'expiry', '2030-01-01 12:00:00', $storage);
    $row = $pdo->query('SELECT status FROM invoices WHERE id=1')->fetchColumn();
    if ($result2 !== 'completed' || $row !== 'cancelled') { throw new RuntimeException('Exact deadline expiry assertion failed'); }
    echo "PASS exact deadline upload=validation-rejected proofs=0 expiry=completed invoice=cancelled\n";
    $reset();
    $pdo->exec("UPDATE invoices SET manual_deadline_cohort=false; UPDATE pengajuan SET updated_at='2029-12-20 00:00:00'");
    Carbon::setTestNow(Carbon::parse('2030-01-01 12:00:00'));
    if ($app[Illuminate\Contracts\Console\Kernel::class]->call('invoices:process-deadlines') !== 0 || $app[Illuminate\Contracts\Console\Kernel::class]->call('pengajuan:expire-unpaid') !== 0) { throw new RuntimeException('Legacy commands failed'); }
    if ($pdo->query('SELECT status FROM pengajuan WHERE id=1')->fetchColumn() !== 'Menunggu Pembayaran' || $pdo->query('SELECT status FROM invoices WHERE id=1')->fetchColumn() !== 'issued') { throw new RuntimeException('Historical issued invoice not preserved'); }
    echo "PASS historical issued manual invoice preserved by both deadline commands\n";
    $reset();
    $pdo->exec("UPDATE invoices SET manual_deadline_cohort=true; UPDATE pengajuan SET updated_at='2029-12-20 00:00:00'; INSERT INTO payments(request_id,status) VALUES (1,'pending')");
    if ($app[Illuminate\Contracts\Console\Kernel::class]->call('invoices:process-deadlines') !== 0 || $app[Illuminate\Contracts\Console\Kernel::class]->call('pengajuan:expire-unpaid') !== 0) { throw new RuntimeException('Gateway commands failed'); }
    if ($pdo->query('SELECT status FROM pengajuan WHERE id=1')->fetchColumn() !== 'Menunggu Pembayaran' || $pdo->query('SELECT status FROM invoices WHERE id=1')->fetchColumn() !== 'issued') { throw new RuntimeException('Gateway payment not preserved'); }
    echo "PASS pending gateway payment preserved by both deadline commands\n";
    $reset();
    $pdo->exec("DELETE FROM payments; UPDATE invoices SET status='draft', manual_deadline_cohort=true");
    if ($app[Illuminate\Contracts\Console\Kernel::class]->call('invoices:process-deadlines') !== 0) { throw new RuntimeException('Draft deadline command failed'); }
    if ($pdo->query('SELECT status FROM pengajuan WHERE id=1')->fetchColumn() !== 'Menunggu Pembayaran' || $pdo->query('SELECT status FROM invoices WHERE id=1')->fetchColumn() !== 'draft') { throw new RuntimeException('Draft invoice processed by deadline command'); }
    echo "PASS draft excluded from manual deadline command\n";
} catch (Throwable $e) {
    $failed = true;
    if (isset($db) && $db->transactionLevel() > 0) { $db->rollBack(); }
    fwrite(STDERR, 'FAIL '.get_class($e).' '.$e->getMessage()."\n");
} finally {
    if ($created && $pdo instanceof PDO) {
        try {
            Guard::assertSafe($pdo, $schema);
            $pdo->exec('DROP SCHEMA "'.$schema.'" CASCADE');
            $check = $pdo->prepare('SELECT EXISTS (SELECT 1 FROM pg_namespace WHERE nspname=?)'); $check->execute([$schema]);
            if ($check->fetchColumn() !== false) { throw new RuntimeException('Schema remains'); }
            echo "PASS isolated schema removed\n";
        } catch (Throwable $e) { $failed=true; fwrite(STDERR, 'CLEANUP FAIL '.$e->getMessage()."\n"); }
    }
    if (is_dir($storage)) {
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($storage, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $item) { $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname()); }
        rmdir($storage);
    }
}
exit($failed ? 1 : 0);

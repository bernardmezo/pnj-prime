<?php

declare(strict_types=1);

// Isolated single-process rehearsal. No .env, reconnect, migrate:fresh, worker or external services.
require dirname(__DIR__, 2).'/vendor/autoload.php';
require __DIR__.'/DeadlineFullPostgresIdentity.php';
require __DIR__.'/DeadlineFullPostgresPdoGuard.php';
require __DIR__.'/DeadlineFullRestrictedDatabaseManager.php';
require __DIR__.'/DeadlineFullBootstrap.php';

use App\Models\MetodePembayaran;
use App\Models\PaymentProof;
use App\Models\Pengajuan;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\User;
use App\Notifications\ManualInvoiceReminder;
use App\Services\InvoiceService;
use App\Services\ManualPreorderPayment;
use Carbon\Carbon;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\PostgresConnection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\Support\DeadlineFullBootstrap;
use Tests\Support\DeadlineFullPostgresPdoGuard as Guard;
use Tests\Support\DeadlineFullRestrictedDatabaseManager;

function check(bool $condition, string $message): void
{
    if (! $condition) { throw new RuntimeException($message); }
    echo "PASS $message\n";
}

$pdo = null;
$schema = null;
$connection = null;
$failed = false;
try {
    $pdo = new PDO('pgsql:host=127.0.0.1;port=5432;dbname=pnj_deadline_full_test', 'pnj_deadline_test', null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    Guard::assertCanCreateSchema($pdo);
    check(! (bool) $pdo->query("SELECT EXISTS (SELECT 1 FROM pg_extension WHERE extname = 'btree_gist')")->fetchColumn(), 'no preexisting btree_gist');
    $schema = 'pnj_deadline_'.bin2hex(random_bytes(16));
    $connection = new PostgresConnection($pdo, 'pnj_deadline_full_test', '', ['name' => 'deadline-full', 'driver' => 'pgsql']);
    $connection->beginTransaction();
    $pdo->exec('CREATE SCHEMA "'.$schema.'"');
    $pdo->exec('SET LOCAL search_path TO "'.$schema.'"');
    Guard::assertSafe($pdo, $schema);
    $pdo->exec('CREATE EXTENSION btree_gist WITH SCHEMA "'.$schema.'"');
    $q = $pdo->query("SELECT n.nspname FROM pg_extension e JOIN pg_namespace n ON n.oid=e.extnamespace WHERE e.extname='btree_gist'");
    check($q->fetchColumn() === $schema, 'extension in isolated schema');
    $scratch = getenv('TMPDIR');
    if (! is_string($scratch) || ! is_dir($scratch)) { throw new RuntimeException('Scratch directory required.'); }
    $scratch = str_replace('\\', '/', $scratch);
    $unique = 'deadline-app-flow-'.bin2hex(random_bytes(16));
    putenv('APP_ENV=testing');
    putenv('APP_CONFIG_CACHE='.$scratch.'/'.$unique.'-config.php');
    putenv('APP_SERVICES_CACHE='.$scratch.'/'.$unique.'-services.php');
    putenv('APP_PACKAGES_CACHE='.$scratch.'/'.$unique.'-packages.php');
    putenv('APP_MAINTENANCE_DRIVER=file');
    $app = require dirname(__DIR__, 2).'/bootstrap/app.php';
    $app->addAbsoluteCachePathPrefix($scratch.'/');
    $app->useEnvironmentPath($scratch);
    $app->loadEnvironmentFrom($unique.'-missing-env');
    $manager = new DeadlineFullRestrictedDatabaseManager($app, $connection, $pdo, $schema);
    DeadlineFullBootstrap::install($app, $manager);
    $app->make(Kernel::class)->bootstrap();
    check($app->make('db') === $manager && Model::getConnectionResolver() === $manager && DB::connection() === $connection && $connection->getPdo() === $pdo, 'application uses guarded PDO');
    $files = glob(dirname(__DIR__, 2).'/database/migrations/*.php');
    if ($files === false) { throw new RuntimeException('Cannot enumerate migrations.'); }
    sort($files, SORT_STRING);
    $excluded = array_filter($files, static fn (string $file): bool => str_starts_with(basename($file), '2026_10_13_'));
    $files = array_values(array_diff($files, $excluded));
    $draft = glob(dirname(__DIR__, 2).'/database/migrations/draft_29_tables/*.php');
    if ($draft === false || ! count($files)) { throw new RuntimeException('Cannot enumerate migration set.'); }
    echo 'Excluded top-level drafts: '.count($excluded).'; draft_29_tables: '.count($draft).PHP_EOL;
    foreach ($files as $file) {
        Guard::assertSafe($pdo, $schema);
        check($connection->getRawPdo() === $pdo && $pdo->inTransaction() && $connection->transactionLevel() === 1, 'migration guard '.basename($file));
        $migration = require $file;
        if ($migration->getConnection() !== null) { throw new RuntimeException('Named migration connection forbidden.'); }
        try { $migration->up(); } catch (Throwable $e) { throw new RuntimeException('Migration failed: '.basename($file), 0, $e); }
    }
    echo 'Applied migrations: '.count($files).PHP_EOL;
    config(['manual_deadlines.enabled' => true, 'queue.default' => 'database', 'queue.connections.database.connection' => 'deadline-full', 'queue.connections.database.after_commit' => false, 'filesystems.disks.local.root' => $scratch.'/'.$unique.'-files', 'cache.default' => 'array']);
    Notification::fake();
    Carbon::setTestNow(Carbon::parse('2029-12-31 22:00:00', 'UTC'));
    $buyer = User::factory()->customer()->create();
    $actor = User::factory()->adminRtpu()->create();
    $owner = User::factory()->create(['role' => 'admin_pengelola']);
    $category = ProductCategory::create(['name' => 'Test only', 'slug' => 'guarded-test', 'is_active' => true]);
    $product = Product::create(['category_id' => $category->id, 'owner_id' => $owner->id, 'name' => 'Test product', 'slug' => 'guarded-product', 'base_price' => 500, 'final_price' => 500, 'meta' => ['availability_status' => 'preorder']]);
    $bank = MetodePembayaran::create(['nama' => 'TEST ONLY', 'tipe' => 'BLU', 'rekening' => 'TEST', 'holder' => 'TEST', 'aktif' => true]);
    $makeInvoice = function (string $code) use ($buyer, $actor, $product, $bank) {
        $request = Pengajuan::create(['code' => $code, 'buyer_id' => $buyer->id, 'product_id' => $product->id, 'tipe' => 'produk', 'jumlah' => 2, 'total' => 1000, 'metode_pengambilan' => 'Ambil di PNJ', 'status' => 'Diajukan']);
        $service = app(InvoiceService::class);
        $invoice = $service->preparePreorder($request, $actor, ['unit_price' => 500, 'tax_rate' => '10.00', 'bank_id' => $bank->id, 'due_date' => '2030-01-01 08:00']);
        $service->approvePreorder($request, $actor);
        return [$request->fresh(), $invoice->fresh()];
    };
    [$expiryRequest, $expiryInvoice] = $makeInvoice('TEST-EXPIRE');
    [$proofRequest, $proofInvoice] = $makeInvoice('TEST-PROOF');
    check($expiryInvoice->status === 'issued' && $proofInvoice->manual_deadline_cohort && $expiryRequest->status === 'Menunggu Pembayaran', 'actual draft preparation and issuance');
    check($app->make('queue')->connection()->getDatabase() === $connection, 'database queue uses guarded transaction connection');
    check(Artisan::call('invoices:process-deadlines') === 0 && DB::table('jobs')->count() === 0, 'deadline command before reminder window');
    Carbon::setTestNow(Carbon::parse('2030-01-01 00:30:00', 'UTC'));
    check(Artisan::call('invoices:process-deadlines') === 0, 'deadline command queues reminders');
    check(DB::table('jobs')->count() === 4 && $expiryInvoice->fresh()->reminded_at !== null, 'two channels per invoice and reminder marker persisted');
    check(Artisan::call('invoices:process-deadlines') === 0 && DB::table('jobs')->count() === 4, 'repeat command does not duplicate reminders');
    $reminder = new ManualInvoiceReminder($proofInvoice->fresh());
    if (! $reminder->shouldSend($buyer, 'mail')) {
        $i = $proofInvoice->fresh();
        echo 'Diagnostic: '.json_encode(['cohort' => $i->manual_deadline_cohort, 'status' => $i->status, 'bank' => (bool) $i->bank_snapshot, 'order' => (bool) $i->order_id, 'future' => $i->due_at->isFuture(), 'due' => $i->due_at->toISOString(), 'now' => now()->toISOString(), 'buyer_ids_equal' => $i->pengajuan->buyer_id === $buyer->id, 'request_status' => $i->pengajuan->status, 'gateway' => $i->pengajuan->payments()->exists(), 'proof' => PaymentProof::where('order_id', $i->order_id)->exists()]).PHP_EOL;
        throw new RuntimeException('reminder eligible before proof');
    }
    echo "PASS reminder eligible before proof\n";
    $filePath = $scratch.'/'.$unique.'-proof.txt';
    file_put_contents($filePath, 'test proof');
    try {
        app(ManualPreorderPayment::class)->upload($proofRequest, $buyer, $bank->id, new UploadedFile($filePath, 'proof.txt', 'text/plain', null, true));
    } finally {
        if (is_file($filePath)) { unlink($filePath); }
    }
    $proof = PaymentProof::where('order_id', $proofInvoice->order_id)->firstOrFail();
    $uploadedPath = $proof->file_path;
    check($proof->verification_status === 'pending' && $proofRequest->fresh()->status === 'Menunggu Verifikasi Pembayaran', 'actual proof upload pending verification');
    check(! $reminder->shouldSend($buyer, 'mail'), 'queued reminder suppressed after proof');
    Carbon::setTestNow(Carbon::parse('2030-01-01 01:00:00', 'UTC'));
    check(Artisan::call('invoices:process-deadlines') === 0, 'deadline command at exact due time');
    check($expiryInvoice->fresh()->status === 'cancelled' && $expiryRequest->fresh()->status === 'Dibatalkan' && $expiryRequest->fresh()->order->status === 'dibatalkan', 'unpaid invoice expires at deadline');
    check($proofInvoice->fresh()->status === 'issued' && $proofRequest->fresh()->status === 'Menunggu Verifikasi Pembayaran', 'proof protects invoice at deadline');
    $readyProduct = Product::create(['category_id' => $category->id, 'owner_id' => $owner->id, 'name' => 'Ready test', 'slug' => 'guarded-ready', 'base_price' => 500, 'final_price' => 500, 'meta' => ['availability_status' => 'ready_stock']]);
    $ready = Pengajuan::create(['code' => 'TEST-READY-REJECT', 'buyer_id' => $buyer->id, 'product_id' => $readyProduct->id, 'tipe' => 'produk', 'jumlah' => 1, 'total' => 500, 'status' => 'Menunggu Verifikasi Pembayaran']);
    $order = $ready->order()->create(['order_number' => 'TEST-READY-REJECT', 'buyer_id' => $buyer->id, 'subtotal' => 500, 'total' => 500, 'status' => 'menunggu_verifikasi']);
    $readyProof = PaymentProof::create(['order_id' => $order->id, 'file_path' => 'test-only/proof.pdf', 'file_name' => 'proof.pdf', 'mime_type' => 'application/pdf', 'verification_status' => 'pending']);
    Illuminate\Support\Facades\Auth::setUser($actor);
    $input = Illuminate\Http\Request::create('/', 'POST', ['catatan' => 'Bukti tidak sesuai']);
    app(App\Http\Controllers\Rtpu\VerifikasiController::class)->rejectBayar($input, $readyProof);
    check($readyProof->fresh()->verification_status === 'rejected' && $readyProof->fresh()->file_path === 'test-only/proof.pdf', 'ready stock rejection preserves proof');
    check($ready->fresh()->status === 'Dibatalkan' && $order->fresh()->status === 'dibatalkan', 'ready stock rejection cancels request and order');
    $ready = $ready->fresh()->load(['product', 'buyer', 'opsi', 'payments', 'order.paymentProofs']);
    $serializer = new ReflectionMethod(App\Http\Controllers\Customer\PengajuanController::class, 'serialize');
    $payload = $serializer->invoke(app(App\Http\Controllers\Customer\PengajuanController::class), $ready);
    check(($payload['payment_proof_rejected'] ?? false) === true, 'customer receives rejected-proof indicator');
    Guard::assertSafe($pdo, $schema);
    check($pdo->inTransaction() && $connection->transactionLevel() === 1, 'same guarded transaction survived application flow');
} catch (Throwable $e) {
    fwrite(STDERR, 'FAIL: '.get_class($e).': '.$e->getMessage().PHP_EOL);
    if ($e->getPrevious()) { fwrite(STDERR, 'Cause: '.$e->getPrevious()->getMessage().PHP_EOL); }
    $failed = true;
} finally {
    Carbon::setTestNow();
    if (isset($unique, $scratch)) {
        $directory = $scratch.'/'.$unique.'-files/bukti';
        if (is_dir($directory)) {
            foreach (glob($directory.'/*') ?: [] as $entry) { if (is_file($entry)) { unlink($entry); } }
            rmdir($directory);
            rmdir(dirname($directory));
        }
    }
    if ($pdo instanceof PDO && $pdo->inTransaction()) { $pdo->rollBack(); }
    if ($pdo instanceof PDO && $schema !== null) {
        $q = $pdo->prepare('SELECT EXISTS (SELECT 1 FROM pg_namespace WHERE nspname = ?)');
        $q->execute([$schema]);
        if ((bool) $q->fetchColumn()) { fwrite(STDERR, "FAIL schema remains after rollback.\n"); $failed = true; }
        else { echo "PASS schema absent after rollback.\n"; }
    }
}
exit($failed ? 1 : 0);

<?php

declare(strict_types=1);

// All writes are restricted to a newly created transactional schema.

// Isolated single-process rehearsal. No .env, reconnect, migrate:fresh, worker or external services.
require dirname(__DIR__, 2).'/vendor/autoload.php';
require __DIR__.'/CatalogPostgresIdentity.php';
require __DIR__.'/CatalogPostgresPdoGuard.php';
require __DIR__.'/CatalogRestrictedDatabaseManager.php';
require __DIR__.'/CatalogBootstrap.php';

use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\PostgresConnection;
use Illuminate\Support\Facades\DB;
use Tests\Support\CatalogBootstrap;
use Tests\Support\CatalogPostgresPdoGuard as Guard;
use Tests\Support\CatalogRestrictedDatabaseManager;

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
    $pdo = new PDO('pgsql:host=127.0.0.1;port=5432;dbname=pnj_catalog_test', 'pnj_deadline_test', null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    Guard::assertCanCreateSchema($pdo);
    check(! (bool) $pdo->query("SELECT EXISTS (SELECT 1 FROM pg_extension WHERE extname = 'btree_gist')")->fetchColumn(), 'no preexisting btree_gist');
    $schema = 'pnj_deadline_'.bin2hex(random_bytes(16));
    $connection = new PostgresConnection($pdo, 'pnj_catalog_test', '', ['name' => 'deadline-full', 'driver' => 'pgsql']);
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
    $unique = 'catalog-app-flow-'.bin2hex(random_bytes(16));
    putenv('APP_ENV=testing');
    putenv('APP_KEY=base64:'.base64_encode(random_bytes(32)));
    putenv('APP_CONFIG_CACHE='.$scratch.'/'.$unique.'-config.php');
    putenv('APP_SERVICES_CACHE='.$scratch.'/'.$unique.'-services.php');
    putenv('APP_PACKAGES_CACHE='.$scratch.'/'.$unique.'-packages.php');
    putenv('APP_MAINTENANCE_DRIVER=file');
    $app = require dirname(__DIR__, 2).'/bootstrap/app.php';
    $app->addAbsoluteCachePathPrefix($scratch.'/');
    $app->useEnvironmentPath($scratch);
    $app->loadEnvironmentFrom($unique.'-missing-env');
    $manager = new CatalogRestrictedDatabaseManager($app, $connection, $pdo, $schema);
    CatalogBootstrap::install($app, $manager);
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
    config(['cache.default' => 'array', 'session.driver' => 'array', 'queue.default' => 'sync']);
    app(\Database\Seeders\UsecaseSeeder::class)->run();
    User::flushPermissionCache();
    $owner = User::factory()->create(['role' => 'admin_pengelola']);
    $rtpu = User::factory()->create(['role' => 'admin_rtpu']);
    $pimpinan = User::factory()->create(['role' => 'pimpinan_rtpu']);
    $category = ProductCategory::create(['name' => 'Catalog fixture', 'slug' => 'catalog-fixture', 'is_active' => true]);
    $makeProduct = static fn (User $creator, string $name) => Product::create([
        'category_id' => $category->id, 'owner_id' => $creator->id,
        'creator_role_snapshot' => $creator->role, 'name' => $name, 'slug' => $name,
        'target_audience' => 'publik', 'base_price' => 100, 'final_price' => 100,
        'curation_status' => 'pending', 'is_active' => false,
    ]);
    $requestFor = static function (User $user, array $input = []) {
        $request = \Illuminate\Http\Request::create('/', 'PATCH', $input);
        $request->setUserResolver(static fn () => $user);
        return $request;
    };
    $public = app(\App\Http\Controllers\Catalog\CatalogController::class);
    $rtpuController = app(\App\Http\Controllers\Rtpu\ProductCurationController::class);
    $pimpinanController = app(\App\Http\Controllers\Pimpinan\ProductCurationController::class);
    $approved = $makeProduct($owner, 'approval-pengelola');
    $rejected = $makeProduct($owner, 'rejection-pengelola');
    $pimpinanApproved = $makeProduct($rtpu, 'approval-rtpu');
    $pimpinanRejected = $makeProduct($rtpu, 'rejection-rtpu');
    $visible = static function (Product $product) use ($public): bool {
        try { $public->show($product->fresh()); return true; }
        catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            if ($e->getStatusCode() !== 404) { throw $e; }
            return false;
        }
    };
    check(! $visible($approved) && ! $visible($rejected), 'pending products are hidden from public detail');
    $denied = false;
    try { $rtpuController->verify($requestFor($rtpu), 'prod-'.$pimpinanApproved->id); }
    catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) { if ($e->getStatusCode() !== 403) { throw $e; } $denied = true; }
    check($denied && $pimpinanApproved->fresh()->curation_status === 'pending', 'wrong reviewer denied without changing product');
    $rtpuController->verify($requestFor($rtpu), 'prod-'.$approved->id);
    $pimpinanController->approve($requestFor($pimpinan), $pimpinanApproved);
    foreach ([[$approved, $rtpu], [$pimpinanApproved, $pimpinan]] as [$product, $reviewer]) {
        $fresh = $product->fresh();
        check($fresh->curation_status === 'approved' && $fresh->is_active && $fresh->approved_by === $reviewer->id && $fresh->approved_at !== null && $visible($fresh), 'approved product published for '.$reviewer->role);
    }
    $rtpuController->reject($requestFor($rtpu, ['catatan' => 'Perbaiki RTPU']), 'prod-'.$rejected->id);
    $pimpinanController->reject($requestFor($pimpinan, ['catatan' => 'Perbaiki pimpinan']), $pimpinanRejected);
    foreach ([[$rejected, 'Perbaiki RTPU'], [$pimpinanRejected, 'Perbaiki pimpinan']] as [$product, $reason]) {
        $fresh = $product->fresh();
        check($fresh->curation_status === 'rejected' && ! $fresh->is_active && $fresh->rejection_reason === $reason && ! $visible($fresh), 'rejection persists reason and remains unpublished');
    }
    $landingRequest = \Illuminate\Http\Request::create('/');
    $landingRequest->headers->set('X-Inertia', 'true');
    $landing = $public->index()->toResponse($landingRequest);
    $landingData = $landing->getData(true)['props']['featured_products'] ?? null;
    check($landingData !== null, 'public landing returns featured products');
    foreach ($landingData as $item) {
        check(array_diff(array_keys($item['owner'] ?? []), ['id', 'name', 'jurusan', 'unit_name']) === [], 'featured owner exposes only public fields');
    }
    $landingJson = json_encode($landingData, JSON_THROW_ON_ERROR);
    check(str_contains($landingJson, 'approval-pengelola') && str_contains($landingJson, 'approval-rtpu') && ! str_contains($landingJson, 'rejection-pengelola') && ! str_contains($landingJson, 'rejection-rtpu'), 'public landing lists only approved fixtures');
    // Exercise the actual HTTP kernel and route middleware, not direct controller calls.
    $kernel = $app->make(\Illuminate\Contracts\Http\Kernel::class);
    $http = static function (string $method, string $url, ?User $user = null, array $data = []) use ($kernel) {
        $guard = auth()->guard();
        $guard->forgetUser();
        if ($user !== null) { $guard->setUser($user); }
        $request = \Illuminate\Http\Request::create($url, $method, $data, [], [], ['HTTP_ACCEPT' => 'application/json']);
        return $kernel->handle($request);
    };
    // Legacy P3M must create and submit through the standard catalog routes.
    $p3m = User::factory()->create(['role' => 'admin_p3m']);
    $payload = ['name' => 'P3M HTTP fixture', 'category_id' => $category->id, 'base_price' => 2500, 'availability_status' => 'tersedia', 'weight' => 1000, 'stock' => 2];
    $beforeProducts = Product::count();
    foreach ([['POST', '/p3m/produk-unggulan'], ['PUT', '/p3m/produk-unggulan/1'], ['PATCH', '/p3m/produk-unggulan/1'], ['DELETE', '/p3m/produk-unggulan/1'], ['POST', '/p3m/produk-unggulan/1/submit']] as [$method, $url]) {
        $status = $http($method, $url, $p3m, $payload)->getStatusCode();
        check(in_array($status, [404, 405], true) && Product::count() === $beforeProducts, 'legacy P3M write denied '.$method.' '.$url.' status '.$status);
    }
    $response = $http('POST', route('pengelola.produk.store', [], false), $p3m, $payload);
    if ($response->getStatusCode() === 500 && isset($response->exception)) { throw $response->exception; }
    check($response->getStatusCode() === 302, 'P3M standard HTTP draft creation status '.$response->getStatusCode());
    $p3mProduct = Product::where('name', $payload['name'])->sole();
    check($p3mProduct->owner_id === $p3m->id && $p3mProduct->creator_role_snapshot === 'admin_p3m' && $p3mProduct->curation_status === 'draft' && ! $p3mProduct->is_active, 'P3M draft retains owner and creator snapshot');
    check($http('POST', route('pengelola.produk.submit', $p3mProduct, false), $p3m)->getStatusCode() === 302 && $p3mProduct->fresh()->curation_status === 'pending', 'P3M standard HTTP submission enters pending');
    check($http('GET', route('catalog.show', $p3mProduct->slug, false))->getStatusCode() === 404, 'P3M pending product hidden');
    check($http('PATCH', route('rtpu.verify.produk.verify', 'prod-'.$p3mProduct->id, false), $rtpu)->getStatusCode() === 302, 'RTPU approves P3M submission through HTTP');
    $p3mProduct = $p3mProduct->fresh();
    check($p3mProduct->curation_status === 'approved' && $p3mProduct->is_active && $p3mProduct->approved_by === $rtpu->id && $http('GET', route('catalog.show', $p3mProduct->slug, false))->getStatusCode() === 200, 'P3M product published after RTPU approval');
    $httpApproved = $makeProduct($owner, 'http-approval');
    $httpRejected = $makeProduct($owner, 'http-rejection');
    $httpLeadApproved = $makeProduct($rtpu, 'http-lead-approval');
    $httpLeadRejected = $makeProduct($rtpu, 'http-lead-rejection');
    $rtpuApproveUrl = route('rtpu.verify.produk.verify', 'prod-'.$httpApproved->id, false);
    $guestResponse = $http('PATCH', $rtpuApproveUrl);
    $guestStatus = $guestResponse->getStatusCode();
    if ($guestStatus === 500 && isset($guestResponse->exception)) { throw $guestResponse->exception; }
    check($guestStatus === 401, 'HTTP guest blocked by auth middleware; status '.$guestStatus);
    check($http('PATCH', $rtpuApproveUrl, $owner)->getStatusCode() === 403 && $httpApproved->fresh()->curation_status === 'pending', 'HTTP wrong role denied without mutation');
    check($http('PATCH', route('rtpu.verify.produk.verify', 'prod-'.$httpLeadApproved->id, false), $rtpu)->getStatusCode() === 403 && $httpLeadApproved->fresh()->curation_status === 'pending', 'HTTP wrong reviewer denied by policy');
    // A role change must not let the original owner review their own submission.
    $promotedOwner = User::factory()->create(['role' => 'admin_pengelola']);
    $selfReview = $makeProduct($promotedOwner, 'http-self-review-after-role-change');
    $promotedOwner->update(['role' => 'admin_rtpu']);
    $promotedOwner = $promotedOwner->fresh();
    $selfReviewUrl = route('rtpu.verify.produk.verify', 'prod-'.$selfReview->id, false);
    $selfReviewStatus = $http('PATCH', $selfReviewUrl, $promotedOwner)->getStatusCode();
    $selfReviewFresh = $selfReview->fresh();
    check($selfReviewStatus === 403 && $selfReviewFresh->owner_id === $promotedOwner->id && $selfReviewFresh->creator_role_snapshot === 'admin_pengelola' && $selfReviewFresh->curation_status === 'pending' && ! $selfReviewFresh->is_active && $selfReviewFresh->approved_by === null && $selfReviewFresh->approved_at === null, 'HTTP self-approval denied after owner role change; status '.$selfReviewStatus);
    check($http('PATCH', $selfReviewUrl, $rtpu)->getStatusCode() === 302 && $selfReview->fresh()->approved_by === $rtpu->id && $selfReview->fresh()->curation_status === 'approved', 'HTTP different RTPU reviewer can approve after owner role change');
    check($http('GET', route('catalog.show', $httpApproved->slug, false))->getStatusCode() === 404, 'HTTP pending public detail hidden');
    check($http('PATCH', $rtpuApproveUrl, $rtpu)->getStatusCode() === 302, 'HTTP RTPU approval redirects');
    check($http('PATCH', route('pimpinan.verify.produk.approve', $httpLeadApproved, false), $pimpinan)->getStatusCode() === 302, 'HTTP pimpinan approval redirects');
    foreach ([[$httpApproved, $rtpu], [$httpLeadApproved, $pimpinan]] as [$product, $reviewer]) {
        $fresh = $product->fresh();
        check($fresh->curation_status === 'approved' && $fresh->is_active && $fresh->approved_by === $reviewer->id && $http('GET', route('catalog.show', $fresh->slug, false))->getStatusCode() === 200, 'HTTP approval publishes correct reviewer product');
    }
    check($http('PATCH', route('rtpu.verify.produk.reject', 'prod-'.$httpRejected->id, false), $rtpu, ['catatan' => 'HTTP RTPU'])->getStatusCode() === 302, 'HTTP RTPU rejection redirects');
    check($http('PATCH', route('pimpinan.verify.produk.reject', $httpLeadRejected, false), $pimpinan, ['catatan' => 'HTTP pimpinan'])->getStatusCode() === 302, 'HTTP pimpinan rejection redirects');
    foreach ([[$httpRejected, 'HTTP RTPU'], [$httpLeadRejected, 'HTTP pimpinan']] as [$product, $reason]) {
        $fresh = $product->fresh();
        check($fresh->curation_status === 'rejected' && ! $fresh->is_active && $fresh->rejection_reason === $reason && $http('GET', route('catalog.show', $fresh->slug, false))->getStatusCode() === 404, 'HTTP rejected product persists reason and remains hidden');
    }
    // Editing an RTPU-owned rejected item is itself the resubmission.
    $resubmitUrl = route('rtpu.layanan.update', $httpLeadRejected, false);
    $resubmitPayload = ['tipe' => 'produk', 'name' => 'HTTP revised RTPU', 'price' => 175];
    check($http('PATCH', $resubmitUrl, $owner, $resubmitPayload)->getStatusCode() === 403 && $httpLeadRejected->fresh()->curation_status === 'rejected', 'HTTP rejected item edit denied to wrong role');
    check($http('PATCH', $resubmitUrl, $rtpu, $resubmitPayload)->getStatusCode() === 302, 'HTTP rejected RTPU item edit resubmits');
    $resubmitted = $httpLeadRejected->fresh();
    check($resubmitted->name === 'HTTP revised RTPU' && $resubmitted->curation_status === 'pending' && ! $resubmitted->is_active && $resubmitted->rejection_reason === null && $resubmitted->approved_by === null && $resubmitted->approved_at === null && $http('GET', route('catalog.show', $resubmitted->slug, false))->getStatusCode() === 404, 'HTTP resubmitted item is revised, pending and hidden');
    check($http('PATCH', route('pimpinan.verify.produk.approve', $resubmitted, false), $pimpinan)->getStatusCode() === 302, 'HTTP pimpinan approves resubmitted item');
    $resubmitted = $resubmitted->fresh();
    check($resubmitted->curation_status === 'approved' && $resubmitted->is_active && $resubmitted->approved_by === $pimpinan->id && $resubmitted->approved_at !== null && $resubmitted->name === 'HTTP revised RTPU' && $http('GET', route('catalog.show', $resubmitted->slug, false))->getStatusCode() === 200, 'HTTP resubmitted item published with revision and correct approver');
    $editResponse = $http('PATCH', route('rtpu.layanan.update', $httpApproved, false), $rtpu, ['tipe' => 'produk', 'name' => 'HTTP edited', 'price' => 125]);
    check($editResponse->getStatusCode() === 302, 'HTTP approved edit redirects; status '.$editResponse->getStatusCode());
    $edited = $httpApproved->fresh();
    check($edited->name === 'HTTP edited' && $edited->curation_status === 'pending' && ! $edited->is_active && $edited->approved_by === null && $edited->approved_at === null && $http('GET', route('catalog.show', $edited->slug, false))->getStatusCode() === 404, 'HTTP edit returns approved item to hidden pending');
    // Each option mutation starts with its own approved RTPU-owned product.
    $otherRtpu = User::factory()->create(['role' => 'admin_rtpu']);
    $optionData = ['jenis' => 'addon', 'nama' => 'Option fixture', 'harga' => 1500, 'satuan' => 'flat'];
    foreach (['store', 'update', 'destroy'] as $action) {
        $product = $makeProduct($rtpu, 'option-'.$action);
        $pimpinanController->approve($requestFor($pimpinan), $product);
        $option = $product->opsi()->create($optionData + ['sumber' => 'admin']);
        $url = $action === 'store' ? route('rtpu.opsi.store', $product, false) : route('rtpu.opsi.'.$action, $option, false);
        $method = ['store' => 'POST', 'update' => 'PATCH', 'destroy' => 'DELETE'][$action];
        $payload = array_replace($optionData, ['nama' => 'Changed option']);
        check($http($method, $url, $otherRtpu, $payload)->getStatusCode() === 403 && $product->fresh()->curation_status === 'approved' && $option->fresh() !== null, 'HTTP option '.$action.' denies non-owner without mutation');
        if ($action !== 'destroy') {
            check($http($method, $url, $rtpu, array_replace($payload, ['satuan' => 'invalid']))->getStatusCode() === 422 && $product->fresh()->curation_status === 'approved' && $option->fresh()->nama === 'Option fixture', 'HTTP invalid option '.$action.' preserves approval and option');
        }
        $response = $http($method, $url, $rtpu, $payload);
        check($response->getStatusCode() === 302, 'HTTP option '.$action.' succeeds; status '.$response->getStatusCode());
        $fresh = $product->fresh();
        check($fresh->curation_status === 'pending' && ! $fresh->is_active && $fresh->approved_by === null && $fresh->approved_at === null && $http('GET', route('catalog.show', $fresh->slug, false))->getStatusCode() === 404, 'HTTP option '.$action.' clears approval and hides product');
        check(match ($action) {
            'store' => $product->opsi()->where('nama', 'Changed option')->exists(),
            'update' => $option->fresh()?->nama === 'Changed option',
            'destroy' => ! $product->opsi()->whereKey($option->id)->exists() && \App\Models\Opsi::withTrashed()->findOrFail($option->id)->trashed(),
        }, 'HTTP option '.$action.' persists mutation');
        check($http('PATCH', route('pimpinan.verify.produk.approve', $fresh, false), $pimpinan)->getStatusCode() === 302 && $fresh->fresh()->curation_status === 'approved' && $http('GET', route('catalog.show', $fresh->slug, false))->getStatusCode() === 200, 'HTTP option '.$action.' product can be reapproved and republished');
    }
    Guard::assertSafe($pdo, $schema);
    check($connection->getRawPdo() === $pdo && $pdo->inTransaction() && $connection->transactionLevel() === 1, 'same guarded transaction survived catalog flow');
} catch (Throwable $e) {
    fwrite(STDERR, "FAIL: ".get_class($e).": ".$e->getMessage().PHP_EOL);
    $failed = true;
} finally {
    if ($connection !== null && $connection->transactionLevel() > 0) { $connection->rollBack(0); }
    if ($pdo instanceof PDO && $pdo->inTransaction()) { $pdo->rollBack(); }
    if ($pdo instanceof PDO && $schema !== null) {
        $q = $pdo->prepare('SELECT EXISTS (SELECT 1 FROM pg_namespace WHERE nspname = ?)');
        $q->execute([$schema]);
        if ($q->fetchColumn()) { fwrite(STDERR, "FAIL schema remains after rollback.\n"); $failed = true; }
        else { echo "PASS schema absent after rollback.\n"; }
    }
}
exit($failed ? 1 : 0);

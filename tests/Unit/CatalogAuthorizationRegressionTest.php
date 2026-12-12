<?php

namespace Tests\Unit;

use App\Http\Controllers\Rtpu\LayananController;
use App\Http\Middleware\EnsurePermission;
use App\Models\AuditLog;
use App\Models\Product;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class CatalogAuthorizationRegressionTest extends TestCase
{
    public function test_denied_catalog_permission_audits_without_non_numeric_entity_id(): void
    {
        $user = new CatalogDeniedUser(['role' => 'admin_p3m']);
        $user->id = 42;
        $this->actingAs($user);
        $request = Request::create('/pengelola/produk', 'GET');
        $request->setUserResolver(fn () => $user);
        $captured = null;
        AuditLog::creating(function (AuditLog $log) use (&$captured) {
            $captured = $log;

            return false;
        });

        try {
            (new EnsurePermission)->handle($request, fn () => response('ok'), 'katalog', 'Lihat');
            self::fail('Expected a forbidden response.');
        } catch (HttpException $exception) {
            self::assertSame(403, $exception->getStatusCode());
        }

        self::assertNull($captured->entity_id);
        self::assertSame(['fitur' => 'katalog', 'aksi' => 'Lihat'], $captured->new_values);
    }

    public function test_rtpu_delete_checks_product_policy_before_deleting(): void
    {
        $user = new CatalogDeniedUser(['role' => 'admin_rtpu']);
        Auth::shouldReceive('user')->andReturn($user);
        $product = \Mockery::mock(Product::class)->makePartial();
        $product->shouldNotReceive('delete');

        $this->expectException(HttpException::class);
        $this->expectExceptionCode(0);
        (new LayananController)->destroy($product);
    }
}

class CatalogDeniedUser extends User
{
    public function canDo(string $fitur, string $aksi = 'Lihat'): bool
    {
        return false;
    }
}

<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class P3mCatalogRouteTest extends TestCase
{
    public function test_p3m_can_access_standard_catalog_routes(): void
    {
        $route = Route::getRoutes()->getByName('pengelola.produk.store');

        $this->assertContains('role:admin_pengelola,admin_p3m,admin_jurusan', $route->gatherMiddleware());
    }

    public function test_legacy_creation_and_approval_routes_are_retired(): void
    {
        foreach (['p3m.produk.store', 'p3m.produk.update', 'p3m.produk.cancel', 'p3m.produk.opsi.store', 'p3m.produk.opsi.update', 'p3m.produk.opsi.destroy', 'pimpinan.verify.approve', 'pimpinan.verify.reject'] as $name) {
            $this->assertNull(Route::getRoutes()->getByName($name), $name);
        }
    }
}

<?php

namespace Tests\Feature;

use App\Models\Pengajuan;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProdukUnggulan;
use App\Models\User;
use Database\Seeders\UsecaseSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTimezoneHttpTest extends TestCase
{
    use RefreshDatabase;

    public function createApplication()
    {
        // Never load the project's environment or cached configuration.
        putenv('APP_ENV=testing');
        putenv('DB_CONNECTION=sqlite');
        putenv('DB_DATABASE=:memory:');
        putenv('DB_URL=');
        putenv('APP_CONFIG_CACHE='.sys_get_temp_dir().'/pnj-timezone-nonexistent-config.php');
        $app = require dirname(__DIR__, 2).'/bootstrap/app.php';
        $app->useEnvironmentPath(sys_get_temp_dir());
        $app->loadEnvironmentFrom('pnj-timezone-nonexistent-env');
        $app->make(Kernel::class)->bootstrap();
        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(UsecaseSeeder::class);
        User::flushPermissionCache();
    }

    public function test_other_dashboard_roles_have_access_with_seeded_permissions(): void
    {
        foreach ([
            'admin_pengelola' => ['/pengelola/dashboard', 'Pengelola/Dashboard'],
            'admin_jurusan' => ['/pengelola/dashboard', 'Pengelola/Dashboard'],
            'direktur' => ['/direktur/dashboard', 'Direktur/Dashboard'],
            'customer' => ['/dashboard', 'Dashboard'],
        ] as $role => [$url, $component]) {
            $user = User::factory()->create(['role' => $role, 'account_status' => 'approved']);
            $this->actingAs($user)->get($url)->assertOk()->assertInertia(fn ($page) => $page->component($component));
        }
    }

    public function test_dashboard_event_timestamps_are_rendered_in_wib_across_roles(): void
    {
        $rtpu = User::factory()->create(['role' => 'admin_rtpu']);
        $p3m = User::factory()->create(['role' => 'admin_p3m']);
        $pimpinan = User::factory()->create(['role' => 'pimpinan_rtpu']);
        $super = User::factory()->create(['role' => 'super_admin']);
        $pending = User::factory()->create(['role' => 'admin_pengelola', 'account_status' => 'pending']);
        $category = ProductCategory::create(['name' => 'Uji', 'slug' => 'uji']);
        $product = Product::create(['owner_id' => $rtpu->id, 'category_id' => $category->id, 'name' => 'Uji', 'slug' => 'uji-produk', 'base_price' => 100, 'final_price' => 100, 'curation_status' => 'pending', 'is_active' => false]);
        $request = Pengajuan::create(['code' => 'TZ-1', 'buyer_id' => $rtpu->id, 'product_id' => $product->id, 'tipe' => 'ruangan', 'status' => 'Diajukan', 'rental_start' => '2026-12-05 08:30:00', 'rental_end' => '2026-12-05 10:30:00']);
        $featured = ProdukUnggulan::create(['code' => 'TZ-P3M', 'owner_id' => $p3m->id, 'name' => 'Uji P3M', 'researcher' => 'R', 'category' => 'Alat', 'price' => 100, 'status' => 'Diajukan']);
        foreach ([$pending, $product, $request, $featured] as $model) {
            $model->timestamps = false;
            $model->forceFill(['created_at' => '2026-12-04 18:30:00', 'updated_at' => '2026-12-04 18:30:00'])->save();
        }
        $this->actingAs($rtpu)->get('/rtpu/dashboard')->assertOk()->assertInertia(fn ($page) => $page->component('Rtpu/Dashboard')->where('recentPengajuan.0.date', '2026-12-05')->where('recentPengajuan.0.time', '01:30'));
        $this->actingAs($p3m)->get('/p3m/dashboard')->assertOk()->assertInertia(fn ($page) => $page->component('P3M/Dashboard')->where('daftar.0.date', '2026-12-05')->where('recentActivities.0.timestamp', '05 Dec, 01:30'));
        $this->actingAs($pimpinan)->get('/pimpinan/dashboard')->assertOk()->assertInertia(fn ($page) => $page->component('Pimpinan/Dashboard')->where('antrean.0.date', '2026-12-05')->where('antreanAkun.0.date', '2026-12-05'));
        $users = $this->actingAs($super)->get('/superadmin/dashboard')->assertOk()->inertiaProps('recentUsers');
        $this->assertSame('2026-12-05', collect($users)->firstWhere('id', $pending->id)['date']);
        $this->actingAs($rtpu)->get('/rtpu/verifikasi/layanan')->assertOk()->assertInertia(fn ($page) => $page->where('antrean.0.rental_start', '05/12/2026 08:30'));
    }
}

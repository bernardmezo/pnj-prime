<?php

namespace Tests\Feature\Api;

use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\User;
use Database\Seeders\UsecaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PengajuanRtpuQueueTest extends TestCase
{
    use RefreshDatabase;

    public function createApplication()
    {
        $app = parent::createApplication();
        $app['config']->set('database.default', 'sqlite');
        $app['config']->set('database.connections.sqlite.database', ':memory:');
        $app['config']->set('database.connections.sqlite.url', null);

        return $app;
    }

    public function test_api_product_submission_appears_in_rtpu_verification_response(): void
    {
        $this->withoutVite();
        $this->seed(UsecaseSeeder::class);
        User::flushPermissionCache();
        $customer = User::factory()->customer()->create();
        $admin = User::factory()->adminRtpu()->create();
        $category = ProductCategory::create(['name' => 'Produk Riset', 'slug' => 'produk-riset-unggulan']);
        $product = Product::create([
            'owner_id' => $customer->id, 'category_id' => $category->id,
            'name' => 'Produk Uji', 'slug' => 'produk-uji', 'base_price' => 100000,
            'final_price' => 100000, 'stock' => 10, 'is_active' => true, 'curation_status' => 'approved',
        ]);

        $created = $this->actingAs($customer, 'sanctum')->postJson('/api/v1/pengajuan', [
            'tipe' => 'produk', 'product_id' => $product->id, 'jumlah' => '1 unit',
        ])->assertCreated()->assertJsonPath('data.status', 'Diajukan');
        $id = $created->json('data.id');

        $this->actingAs($admin, 'web')->get(route('rtpu.verify.layanan'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Rtpu/Verifikasi/Layanan')
                ->has('antrean', 1)
                ->where('antrean.0.id', $id)
                ->where('antrean.0.status', 'Diajukan')
                ->where('antrean.0.layanan', $product->name)
                ->where('antrean.0.customer', $customer->name));
    }
}

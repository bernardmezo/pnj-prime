<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\User;
use Database\Seeders\ProductCategorySeeder;
use Database\Seeders\SettingSeeder;
use Database\Seeders\TaxRateSeeder;
use Database\Seeders\UsecaseSeeder;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CreatorCatalogCurationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        throw new \RuntimeException('Unsafe catalog test isolation: use the guarded catalog harness instead.');
        $connection = DB::connection();
        $identity = $connection->selectOne('select current_database() as db, current_user as role, inet_server_addr()::text as host, inet_server_port() as port');
        if ($connection->getDriverName() !== 'pgsql' || $identity->db !== 'pnj_deadline_full_test' || $identity->role !== 'pnj_deadline_test' || $identity->host !== '127.0.0.1/32' || $identity->port !== 5432) {
            throw new \RuntimeException('Refusing to write to an unapproved test database.');
        }
        $connection->statement('SET search_path TO catalog_curation_test, public');
        $connection->beginTransaction();
        $this->beforeApplicationDestroyed(fn () => $connection->rollBack());
        $this->withoutVite();
        $this->seed([ProductCategorySeeder::class, SettingSeeder::class, TaxRateSeeder::class, UsecaseSeeder::class]);
    }

    public function test_reviewer_cannot_approve_own_product_after_role_change(): void
    {
        $reviewer = User::factory()->create(['role' => 'admin_rtpu']);
        $category = ProductCategory::where('slug', 'jasa-layanan')->firstOrFail();
        $product = Product::create([
            'owner_id' => $reviewer->id, 'category_id' => $category->id,
            'name' => 'Self approval test', 'slug' => 'self-approval-test',
            'base_price' => 100, 'final_price' => 100, 'is_active' => false,
            'curation_status' => 'pending', 'creator_role_snapshot' => 'admin_p3m',
        ]);

        $this->actingAs($reviewer)->patch(route('rtpu.verify.produk.verify', 'prod-'.$product->id))->assertForbidden();
        $this->assertSame('pending', $product->fresh()->curation_status);
        $this->assertFalse((bool) $product->fresh()->is_active);
        $this->assertNull($product->fresh()->approved_by);
    }

    public function test_rtpu_authored_product_requires_pimpinan(): void
    {
        $rtpu = User::factory()->create(['role' => 'admin_rtpu']);
        $otherRtpu = User::factory()->create(['role' => 'admin_rtpu']);
        $pimpinan = User::factory()->create(['role' => 'pimpinan_rtpu']);
        $category = ProductCategory::where('slug', 'jasa-layanan')->firstOrFail();
        $this->actingAs($rtpu)->post(route('rtpu.layanan.store'), [
            'tipe' => 'jasa', 'category_id' => $category->id, 'name' => 'Creator curation test', 'price' => 100, 'active' => true,
        ])->assertSessionHasNoErrors()->assertRedirect();
        $product = Product::where('name', 'Creator curation test')->firstOrFail();
        $this->assertSame('pending', $product->curation_status);
        $this->assertFalse((bool) $product->is_active);
        $this->assertNull($product->approved_by);
        $this->actingAs($otherRtpu)->put(route('rtpu.layanan.update', $product), [
            'tipe' => 'jasa', 'name' => $product->name, 'price' => 100, 'active' => true,
        ])->assertRedirect();
        $this->assertFalse((bool) $product->fresh()->is_active);
        $this->actingAs($otherRtpu)->patch(route('rtpu.verify.produk.verify', 'prod-'.$product->id))->assertForbidden();
        $this->actingAs($pimpinan)->patch(route('pimpinan.verify.produk.approve', $product))->assertRedirect();
        $this->assertSame('approved', $product->fresh()->curation_status);
        $this->assertSame($pimpinan->id, $product->fresh()->approved_by);
    }
}

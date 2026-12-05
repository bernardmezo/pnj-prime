<?php

namespace Tests\Feature\Api;

use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PengajuanProductEligibilityTest extends TestCase
{
    use RefreshDatabase;

    private User $customer;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->customer = User::factory()->customer()->create();
        $category = ProductCategory::create(['name' => 'Produk Riset', 'slug' => 'produk-riset-unggulan']);
        $this->product = Product::create([
            'owner_id' => $this->customer->id,
            'category_id' => $category->id,
            'name' => 'Produk Uji',
            'slug' => 'produk-uji',
            'base_price' => 100000,
            'final_price' => 100000,
            'stock' => 10,
            'is_active' => true,
            'curation_status' => 'approved',
            'target_audience' => 'publik',
        ]);
    }

    public function test_submission_rejects_out_of_stock_product(): void
    {
        $this->product->update(['stock' => 0]);

        $this->assertProductRejected('produk', 'jumlah');
    }

    public function test_submission_rejects_inactive_product(): void
    {
        $this->product->update(['is_active' => false]);

        $this->assertProductRejected('produk', 'product_id');
    }

    public function test_submission_rejects_internal_product(): void
    {
        $this->product->update(['target_audience' => 'internal']);

        $this->assertProductRejected('produk', 'product_id');
    }

    public function test_submission_rejects_unapproved_product(): void
    {
        $this->product->update(['curation_status' => 'pending']);

        $this->assertProductRejected('produk', 'product_id');
    }

    public function test_submission_rejects_quantity_above_available_stock(): void
    {
        $this->actingAs($this->customer, 'sanctum')->postJson('/api/v1/pengajuan', [
            'tipe' => 'produk', 'product_id' => $this->product->id, 'jumlah' => '11 unit',
        ])->assertUnprocessable()->assertJsonValidationErrors('jumlah');
        $this->assertDatabaseCount('pengajuan', 0);
    }

    public function test_submission_rejects_product_type_mismatch(): void
    {
        $this->assertProductRejected('jasa', 'tipe');
    }

    private function assertProductRejected(string $type, string $errorField): void
    {
        $response = $this->actingAs($this->customer, 'sanctum')->postJson('/api/v1/pengajuan', [
            'tipe' => $type,
            'product_id' => $this->product->id,
            'jumlah' => '1 unit',
        ]);

        $this->assertDatabaseMissing('pengajuan', [
            'buyer_id' => $this->customer->id,
            'product_id' => $this->product->id,
        ]);
        $response->assertUnprocessable()->assertJsonValidationErrors($errorField);
    }
}

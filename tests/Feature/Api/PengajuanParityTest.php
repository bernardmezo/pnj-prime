<?php

namespace Tests\Feature\Api;

use App\Models\Pengajuan;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PengajuanParityTest extends TestCase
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
            'owner_id' => $this->customer->id, 'category_id' => $category->id,
            'name' => 'Produk Uji', 'slug' => 'produk-uji', 'base_price' => 100000,
            'final_price' => 100000, 'stock' => 10, 'is_active' => true, 'curation_status' => 'approved',
        ]);
    }

    public function test_product_submission_enters_verification_queue_with_initial_history(): void
    {
        $response = $this->actingAs($this->customer, 'sanctum')->postJson('/api/v1/pengajuan', [
            'tipe' => 'produk', 'product_id' => $this->product->id, 'jumlah' => '1 unit',
        ]);

        $response->assertCreated()->assertJsonPath('data.status', 'Diajukan');
        $pengajuan = Pengajuan::findOrFail($response->json('data.id'));
        $this->assertSame('Diajukan', $pengajuan->history[0]['status']);
        $this->assertTrue(Pengajuan::whereKey($pengajuan->id)->whereIn('status', ['Diajukan', 'Menunggu Invoice'])->exists());
    }

    public function test_product_submission_snapshots_selected_and_included_options(): void
    {
        $included = $this->product->opsi()->create([
            'jenis' => 'termasuk', 'nama' => 'Kemasan', 'harga' => 0, 'satuan' => 'flat', 'aktif' => true,
        ]);
        $addon = $this->product->opsi()->create([
            'jenis' => 'addon', 'nama' => 'Tambahan', 'harga' => 5000, 'satuan' => 'flat', 'aktif' => true,
        ]);
        $response = $this->actingAs($this->customer, 'sanctum')->postJson('/api/v1/pengajuan', [
            'tipe' => 'produk', 'product_id' => $this->product->id, 'jumlah' => '1 unit',
            'opsi' => [['id' => $addon->id, 'qty' => 2]],
        ]);

        $response->assertCreated();
        $pengajuan = Pengajuan::findOrFail($response->json('data.id'));
        $this->assertEquals(110000, $pengajuan->total);
        $this->assertDatabaseHas('pengajuan_opsi', ['pengajuan_id' => $pengajuan->id, 'opsi_id' => $included->id, 'nama' => 'Kemasan', 'subtotal' => 0]);
        $this->assertDatabaseHas('pengajuan_opsi', ['pengajuan_id' => $pengajuan->id, 'opsi_id' => $addon->id, 'nama' => 'Tambahan', 'harga' => 5000, 'qty' => 2, 'subtotal' => 10000]);
        $addon->update(['nama' => 'Berubah', 'harga' => 9000]);
        $this->assertSame('Tambahan', $pengajuan->opsi()->where('opsi_id', $addon->id)->firstOrFail()->nama);
    }
}

<?php

namespace Tests\Feature;

use App\Models\Pengajuan;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class WibBookingDateTest extends TestCase
{
    use RefreshDatabase;

    public function test_service_dates_use_wib_day_on_web_create_edit_and_api(): void
    {
        $this->travelTo(Carbon::parse('2030-01-03 18:00:00', 'UTC')); // 4 Jan 01:00 WIB
        $this->seed(\Database\Seeders\UsecaseSeeder::class);
        $this->seed(\Database\Seeders\ProductCategorySeeder::class);
        $this->seed(\Database\Seeders\SettingSeeder::class);
        $this->seed(\Database\Seeders\TaxRateSeeder::class);
        User::flushPermissionCache();
        $customer = User::factory()->customer()->create();
        $customer->tenantProfile()->create(['company_name' => 'Perusahaan Uji']);
        $category = ProductCategory::firstOrCreate(['slug' => 'jasa-layanan'], ['name' => 'Jasa', 'is_active' => true]);
        $product = Product::create([
            'owner_id' => $customer->id, 'category_id' => $category->id,
            'name' => 'Jasa WIB', 'slug' => 'jasa-wib', 'base_price' => 100000,
            'final_price' => 100000, 'is_active' => true, 'curation_status' => 'approved',
            'meta' => ['operational_days' => [1, 2, 3, 4, 5, 6, 7]],
        ]);
        $payload = ['tipe' => 'jasa', 'product_id' => $product->id, 'tanggal' => '2030-01-03'];
        $this->actingAs($customer)->post(route('customer.pengajuan.store'), $payload)->assertSessionHasErrors('tanggal');
        $existing = Pengajuan::create(['code' => 'WIB-EDIT', 'buyer_id' => $customer->id, 'product_id' => $product->id, 'tipe' => 'jasa', 'status' => 'Diajukan', 'total' => 100000, 'tanggal' => '2030-01-02']);
        $this->patch(route('customer.pengajuan.update', $existing), ['tanggal' => '2030-01-03'])->assertSessionHasErrors('tanggal');
        $this->patch(route('customer.pengajuan.update', $existing), ['tanggal' => '2030-01-02'])->assertSessionHasNoErrors();
        $this->actingAs($customer, 'sanctum')->postJson('/api/v1/pengajuan', $payload)->assertUnprocessable()->assertJsonValidationErrors('tanggal');
    }
}

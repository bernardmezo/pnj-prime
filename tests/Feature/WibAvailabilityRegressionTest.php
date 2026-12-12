<?php

namespace Tests\Feature;

use App\Models\Pengajuan;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\RoomBooking;
use App\Models\User;
use App\Services\ServiceAvailability;
use Database\Seeders\ProductCategorySeeder;
use Database\Seeders\SettingSeeder;
use Database\Seeders\TaxRateSeeder;
use Database\Seeders\UsecaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class WibAvailabilityRegressionTest extends TestCase
{
    use RefreshDatabase;

    public function test_offset_rental_is_normalized_to_wib_wall_time(): void
    {
        $this->travelTo(Carbon::parse('2029-12-31 00:00:00', 'UTC'));
        $this->seed(UsecaseSeeder::class);
        $this->seed(ProductCategorySeeder::class);
        $this->seed(SettingSeeder::class);
        $this->seed(TaxRateSeeder::class);
        $customer = User::factory()->customer()->create();
        $category = ProductCategory::firstOrCreate(['slug' => 'sewa-fasilitas'], ['name' => 'Sewa', 'is_active' => true]);
        $product = Product::create(['owner_id' => $customer->id, 'category_id' => $category->id, 'name' => 'Room', 'slug' => 'wib-offset-room', 'base_price' => 100000, 'final_price' => 100000, 'is_active' => true, 'curation_status' => 'approved', 'meta' => ['satuan' => 'hari']]);
        $response = $this->actingAs($customer, 'sanctum')->postJson('/api/v1/pengajuan', [
            'tipe' => 'ruangan', 'product_id' => $product->id, 'rental_start' => '2030-01-04T02:00:00+00:00', 'rental_end' => '2030-01-04T03:00:00+00:00',
            'renter_data' => ['company_name' => 'PT Uji', 'ktp_number' => '3174000000000001'],
        ])->assertCreated();
        $p = Pengajuan::findOrFail($response->json('data.id'));
        $this->assertSame('2030-01-04 09:00', $p->rental_start->format('Y-m-d H:i'));
        $this->assertSame('2030-01-04 02:00', RoomBooking::where('pengajuan_id', $p->id)->firstOrFail()->starts_at->utc()->format('Y-m-d H:i'));
    }

    public function test_elapsed_wib_wall_time_is_rejected(): void
    {
        $this->travelTo(Carbon::parse('2030-01-04 02:00:00', 'UTC'));
        $product = new Product(['meta' => ['operational_days' => [1, 2, 3, 4, 5]]]);
        $product->setRelation('category', new ProductCategory(['slug' => 'sewa-fasilitas']));

        $this->expectException(ValidationException::class);
        ServiceAvailability::assertAvailable($product, Carbon::parse('2030-01-04 08:30'), Carbon::parse('2030-01-04 10:00'));
    }
}

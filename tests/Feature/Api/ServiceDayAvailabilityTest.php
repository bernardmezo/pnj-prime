<?php

namespace Tests\Feature\Api;

use App\Models\AcademicCalendarDate;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ServiceDayAvailabilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_api_enforces_service_days_and_academic_closures(): void
    {
        $this->travelTo(Carbon::parse('2029-12-31 10:00:00'));
        $customer = User::factory()->customer()->create();
        $category = ProductCategory::firstOrCreate(['slug' => 'jasa-layanan'], ['name' => 'Jasa / Layanan', 'is_active' => true]);
        $product = Product::create([
            'owner_id' => $customer->id, 'category_id' => $category->id,
            'name' => 'Jasa Uji', 'slug' => 'jasa-uji', 'base_price' => 100000,
            'final_price' => 100000, 'is_active' => true, 'curation_status' => 'approved',
            'meta' => ['operational_days' => [1, 2, 3, 4]],
        ]);
        $payload = ['tipe' => 'jasa', 'product_id' => $product->id, 'tanggal' => '2030-01-04'];
        $this->actingAs($customer, 'sanctum')->postJson('/api/v1/pengajuan', $payload)->assertUnprocessable()->assertJsonValidationErrors('jadwal');
        $product->update(['meta' => ['operational_days' => [1, 2, 3, 4, 5]]]);
        AcademicCalendarDate::create(['date' => '2030-01-04', 'type' => 'academic_closed', 'title' => 'Libur']);
        $this->postJson('/api/v1/pengajuan', $payload)->assertUnprocessable()->assertJsonValidationErrors('jadwal');
        AcademicCalendarDate::query()->delete();
        $this->postJson('/api/v1/pengajuan', $payload)->assertCreated();
        $this->assertDatabaseCount('pengajuan', 1);
    }
}

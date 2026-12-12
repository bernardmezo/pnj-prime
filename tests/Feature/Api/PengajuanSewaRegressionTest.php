<?php

namespace Tests\Feature\Api;

use App\Models\Pengajuan;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\RoomBooking;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\ProductCategorySeeder;
use Database\Seeders\SettingSeeder;
use Database\Seeders\TaxRateSeeder;
use Database\Seeders\UsecaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PengajuanSewaRegressionTest extends TestCase
{
    use RefreshDatabase;

    private User $customer;

    private Product $room;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-11-23 09:00:00'));
        $this->seed(UsecaseSeeder::class);
        $this->seed(ProductCategorySeeder::class);
        $this->seed(SettingSeeder::class);
        $this->seed(TaxRateSeeder::class);
        User::flushPermissionCache();

        $this->customer = User::factory()->customer()->create();
        $owner = User::factory()->create(['role' => 'admin_pengelola']);
        $category = ProductCategory::firstOrCreate(['slug' => 'sewa-fasilitas'], ['name' => 'Sewa Fasilitas', 'is_active' => true]);
        $this->room = Product::create([
            'owner_id' => $owner->id, 'category_id' => $category->id, 'name' => 'Aula Uji', 'slug' => 'aula-uji',
            'base_price' => 1000000, 'final_price' => 1000000, 'is_active' => true, 'curation_status' => 'approved',
            'meta' => ['satuan' => 'hari'],
        ]);
    }

    private function payload(): array
    {
        return [
            'tipe' => 'ruangan', 'product_id' => $this->room->id, 'keperluan' => 'Seminar',
            'rental_start' => now()->addDays(10)->format('Y-m-d\TH:i'),
            'rental_end' => now()->addDays(11)->format('Y-m-d\TH:i'),
            'renter_data' => ['company_name' => 'PT Uji', 'ktp_number' => '3174000000000001'],
        ];
    }

    public function test_rental_dates_are_required(): void
    {
        $payload = $this->payload();
        unset($payload['rental_start'], $payload['rental_end']);

        $this->actingAs($this->customer, 'sanctum')->postJson('/api/v1/pengajuan', $payload)
            ->assertUnprocessable()->assertJsonValidationErrors(['rental_start', 'rental_end']);
        $this->assertDatabaseCount('pengajuan', 0);
        $this->assertDatabaseCount('room_bookings', 0);
    }

    public function test_rental_submission_reserves_requested_period(): void
    {
        $payload = $this->payload();
        $response = $this->actingAs($this->customer, 'sanctum')->postJson('/api/v1/pengajuan', $payload)->assertCreated();
        $pengajuan = Pengajuan::findOrFail($response->json('data.id'));
        $this->assertSame($payload['rental_start'], $pengajuan->rental_start?->format('Y-m-d\TH:i'));
        $this->assertSame($payload['rental_end'], $pengajuan->rental_end?->format('Y-m-d\TH:i'));
        $booking = RoomBooking::where('pengajuan_id', $pengajuan->id)->firstOrFail();
        $this->assertSame($this->room->id, $booking->product_id);
        $this->assertSame('ACTIVE', $booking->status);
        $this->assertSame($payload['rental_start'], $booking->starts_at->copy()->timezone('Asia/Jakarta')->format('Y-m-d\TH:i'));
        $this->assertSame($payload['rental_end'], $booking->ends_at->copy()->timezone('Asia/Jakarta')->format('Y-m-d\TH:i'));
    }

    public function test_conflicting_rental_does_not_leave_partial_submission(): void
    {
        $this->customer->tenantProfile()->create(['company_name' => 'Perusahaan Uji']);
        $this->actingAs($this->customer)->post(route('customer.pengajuan.store'), $this->payload())
            ->assertSessionHasNoErrors();
        $this->assertDatabaseCount('pengajuan', 1);
        $this->assertSame(1, RoomBooking::where('status', 'ACTIVE')->count());
        $optionCount = \DB::table('pengajuan_opsi')->count();
        $payload = $this->payload();
        $payload['rental_start'] = now()->addDays(10)->addHours(3)->format('Y-m-d\TH:i');
        $payload['rental_end'] = now()->addDays(11)->addHours(3)->format('Y-m-d\TH:i');

        $this->actingAs(User::factory()->customer()->create(), 'sanctum')
            ->postJson('/api/v1/pengajuan', $payload)->assertUnprocessable();
        $this->assertDatabaseCount('pengajuan', 1);
        $this->assertDatabaseCount('room_bookings', 1);
        $this->assertSame(1, RoomBooking::where('status', 'ACTIVE')->count());
        $this->assertSame($optionCount, \DB::table('pengajuan_opsi')->count());
    }
}

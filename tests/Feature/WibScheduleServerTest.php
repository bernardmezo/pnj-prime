<?php

namespace Tests\Feature;

use App\Models\Pengajuan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class WibScheduleServerTest extends TestCase
{
    use RefreshDatabase;

    public function test_api_rental_rejects_previous_wib_date(): void
    {
        $this->travelTo(Carbon::parse('2030-01-03 18:00:00', 'UTC'));
        $buyer = User::factory()->customer()->create();
        $this->actingAs($buyer, 'sanctum')->postJson('/api/v1/pengajuan', [
            'tipe' => 'ruangan', 'product_id' => 99999,
            'rental_start' => '2030-01-03 23:30', 'rental_end' => '2030-01-04 01:00',
        ])->assertUnprocessable()->assertJsonValidationErrors('rental_start');
    }

    public function test_reminder_uses_wib_tomorrow_after_utc_evening(): void
    {
        $this->travelTo(Carbon::parse('2030-01-03 18:00:00', 'UTC'));
        $buyer = User::factory()->customer()->create();
        $booking = Pengajuan::create(['code' => 'WIB-REMIND', 'buyer_id' => $buyer->id, 'tipe' => 'jasa', 'status' => 'Lunas', 'total' => 100, 'jadwal_mulai' => '2030-01-05 08:00:00']);
        $this->artisan('pengajuan:send-schedule-reminders')->assertExitCode(1);
    }

    public function test_legacy_service_wall_time_starts_at_wib_boundary(): void
    {
        \Illuminate\Support\Facades\Notification::fake();
        $this->travelTo(Carbon::parse('2030-01-03 17:00:00', 'UTC'));
        $buyer = User::factory()->customer()->create();
        $owner = User::factory()->create(['role' => 'admin_pengelola']);
        $category = \App\Models\ProductCategory::create(['name' => 'Jasa WIB', 'slug' => 'jasa-wib-test', 'is_active' => true]);
        $product = \App\Models\Product::create(['owner_id' => $owner->id, 'category_id' => $category->id, 'name' => 'Jasa', 'slug' => 'jasa-wib-test', 'base_price' => 100, 'final_price' => 100, 'is_active' => true, 'curation_status' => 'approved']);
        $booking = Pengajuan::create(['code' => 'WIB-JASA', 'buyer_id' => $buyer->id, 'product_id' => $product->id, 'tipe' => 'jasa', 'status' => 'Lunas', 'total' => 100, 'jadwal_mulai' => '2030-01-04 00:01:00']);
        $booking->forceFill(['jasa_auto_start' => true])->save();
        $this->artisan('pengajuan:advance-jasa')->assertSuccessful();
        $this->assertSame('Lunas', $booking->fresh()->status);
        $this->travelTo(Carbon::parse('2030-01-03 17:01:00', 'UTC'));
        $this->artisan('pengajuan:advance-jasa')->assertSuccessful();
        $this->assertSame('Dikerjakan', $booking->fresh()->status);
        $this->assertSame('2030-01-04 00:01:00', $booking->fresh()->jadwal_mulai->format('Y-m-d H:i:s'));
    }

    public function test_legacy_rental_wall_time_starts_and_finishes_at_wib_boundaries(): void
    {
        $this->travelTo(Carbon::parse('2030-01-03 17:00:00', 'UTC'));
        $buyer = User::factory()->customer()->create();
        $booking = Pengajuan::create(['code' => 'WIB-RENT', 'buyer_id' => $buyer->id, 'tipe' => 'ruangan', 'status' => 'Lunas', 'total' => 100, 'rental_start' => '2030-01-04 00:01:00', 'rental_end' => '2030-01-04 01:00:00']);
        $this->artisan('pengajuan:advance-rentals')->assertSuccessful();
        $this->assertSame('Lunas', $booking->fresh()->status);
        $this->travelTo(Carbon::parse('2030-01-03 17:01:00', 'UTC'));
        $this->artisan('pengajuan:advance-rentals')->assertSuccessful();
        $this->assertSame('Berjalan', $booking->fresh()->status);
        $this->assertSame('2030-01-04 00:01:00', $booking->fresh()->rental_start->format('Y-m-d H:i:s'));
        $this->travelTo(Carbon::parse('2030-01-03 18:00:00', 'UTC'));
        $this->artisan('pengajuan:advance-rentals')->assertSuccessful();
        $this->assertSame('Selesai', $booking->fresh()->status);
    }
}

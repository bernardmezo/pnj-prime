<?php

namespace Tests\Feature;

use App\Models\Pengajuan;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\User;
use App\Services\RoomBookingService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RoomBookingWibPostgresTest extends TestCase
{
    use DatabaseTransactions;

    public function test_carbon_instant_is_not_reinterpreted_as_wib_wall_time(): void
    {
        $this->assertSame('pgsql', DB::getDriverName());
        $this->assertStringStartsWith('pnj_booking_wib_test_', DB::connection()->getDatabaseName());
        $user = User::factory()->create(['role' => 'customer']);
        $category = ProductCategory::create(['name' => 'Test room', 'slug' => 'wib-carbon-room']);
        $product = Product::create(['owner_id' => $user->id, 'category_id' => $category->id, 'name' => 'Test room', 'slug' => 'wib-carbon-room', 'base_price' => 100, 'final_price' => 100, 'stock' => 1, 'is_active' => true, 'curation_status' => 'approved']);
        $pengajuan = Pengajuan::create(['code' => 'WIB-CARBON-TEST', 'buyer_id' => $user->id, 'product_id' => $product->id, 'tipe' => 'ruangan', 'status' => 'Diajukan']);
        $start = Carbon::parse('2030-01-04 02:00:00', 'UTC');
        $end = $start->copy()->addHour();

        $booking = app(RoomBookingService::class)->reserve($product->id, $pengajuan->id, $start, $end);
        $instant = DB::selectOne("select to_char(starts_at at time zone 'UTC', 'YYYY-MM-DD HH24:MI') as instant from room_bookings where id = ?", [$booking->id]);
        $this->assertSame('2030-01-04 02:00', $instant->instant);
        $this->assertSame('2030-01-04 02:00', $start->format('Y-m-d H:i'));
    }

    public function test_booking_wall_time_is_stored_as_the_correct_wib_instant(): void
    {
        $this->assertSame('pgsql', DB::getDriverName());
        $this->assertStringStartsWith('pnj_booking_wib_test_', DB::connection()->getDatabaseName());
        $user = User::factory()->create(['role' => 'customer']);
        $category = ProductCategory::create(['name' => 'Test room', 'slug' => 'wib-test-room']);
        $product = Product::create(['owner_id' => $user->id, 'category_id' => $category->id, 'name' => 'Test room', 'slug' => 'wib-test-room', 'base_price' => 100, 'final_price' => 100, 'stock' => 1, 'is_active' => true, 'curation_status' => 'approved']);
        $pengajuan = Pengajuan::create(['code' => 'WIB-BOOKING-TEST', 'buyer_id' => $user->id, 'product_id' => $product->id, 'tipe' => 'ruangan', 'status' => 'Diajukan']);

        $booking = app(RoomBookingService::class)->reserve($product->id, $pengajuan->id, '2030-01-04 02:00+00:00', '2030-01-04 03:00+00:00');
        $instant = DB::selectOne("select to_char(starts_at at time zone 'UTC', 'YYYY-MM-DD HH24:MI') as instant from room_bookings where id = ?", [$booking->id]);
        $this->assertSame('2030-01-04 02:00', $instant->instant);
        $this->assertSame('UTC', DB::selectOne('show timezone')->TimeZone);

        $this->travelTo(Carbon::parse('2030-01-04 02:30:00', 'UTC'));
        app(RoomBookingService::class)->releaseForPengajuan($pengajuan->id);
        $release = DB::selectOne("select to_char(released_at at time zone 'UTC', 'YYYY-MM-DD HH24:MI') as instant from room_bookings where id = ?", [$booking->id]);
        $this->assertSame('2030-01-04 02:30', $release->instant);
        $this->travelBack();
    }
}

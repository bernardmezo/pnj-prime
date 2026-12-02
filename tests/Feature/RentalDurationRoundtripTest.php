<?php

namespace Tests\Feature;

use App\Models\Pengajuan;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\User;
use Database\Seeders\UsecaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RentalDurationRoundtripTest extends TestCase
{
    use RefreshDatabase;

    public function createApplication()
    {
        $app = parent::createApplication();
        $app['config']->set('database.default', 'sqlite');
        $app['config']->set('database.connections.sqlite', ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true]);
        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(\Illuminate\Support\Carbon::parse('2029-12-31 10:00'));
        $this->seed(UsecaseSeeder::class);
        User::flushPermissionCache();
        $this->actingAs(User::factory()->customer()->create());
    }

    private function room(string $unit = 'hari'): Product
    {
        $category = ProductCategory::firstOrCreate(['slug' => 'sewa-fasilitas'], ['name' => 'Sewa', 'is_active' => true]);
        return Product::create(['owner_id' => User::factory()->create(['role' => 'admin_pengelola'])->id, 'category_id' => $category->id, 'name' => 'Room', 'slug' => 'room', 'base_price' => 100000, 'final_price' => 100000, 'is_active' => true, 'curation_status' => 'approved', 'meta' => ['satuan' => $unit, 'operational_days' => [1,2,3,4,5,6,7], 'operational_start' => '08:00', 'operational_end' => '16:00']]);
    }

    public function test_daily_quote_matches_store_for_one_and_two_days_despite_client_duration(): void
    {
        $room = $this->room();
        foreach ([['2030-01-07T09:00', '2030-01-07T15:00', 1], ['2030-01-08T09:00', '2030-01-09T15:00', 2]] as [$start, $end, $days]) {
            $payload = ['tipe' => 'ruangan', 'product_id' => $room->id, 'rental_start' => $start, 'rental_end' => $end, 'jumlah' => '99', 'jam_mulai' => '10:00', 'jam_selesai' => '11:00', 'total' => 1];
            $quote = $this->postJson(route('customer.pengajuan.hitung'), $payload)->assertOk()->json();
            $this->assertSame($days, $quote['lines'][0]['multiplier']);
            $this->assertSame($days * 100000, $quote['subtotal']);
            $this->post(route('customer.pengajuan.store'), $payload)->assertRedirect()->assertSessionHasNoErrors();
            $stored = Pengajuan::latest('id')->firstOrFail();
            $this->assertSame($quote['subtotal'], (int) $stored->total);
            $this->assertSame($days, $stored->rental_billing_duration);
            $this->assertSame('per_hari', $stored->rental_billing_unit);
        }
    }

    public function test_checkout_price_and_duration_survive_invoice_approval(): void
    {
        $room = $this->room();
        $payload = ['tipe' => 'ruangan', 'product_id' => $room->id, 'rental_start' => '2030-01-07T09:00', 'rental_end' => '2030-01-08T15:00'];
        $quote = $this->postJson(route('customer.pengajuan.hitung'), $payload)->assertOk()->json();
        $this->post(route('customer.pengajuan.store'), $payload)->assertSessionHasNoErrors();
        $stored = Pengajuan::firstOrFail();
        $bank = \App\Models\MetodePembayaran::create(['nama' => 'Test BLU', 'tipe' => 'BLU', 'rekening' => 'TEST', 'holder' => 'TEST', 'aktif' => true]);
        $staff = User::factory()->adminRtpu()->create();
        $this->actingAs($staff)->patch(route('rtpu.verify.layanan.approve', $stored->id), ['bank_id' => $bank->id, 'due_date' => '2030-01-10', 'tax_rate' => '10'])->assertSessionHasNoErrors();
        $stored->refresh();
        $this->assertSame($quote['subtotal'], (int) $stored->invoices()->firstOrFail()->subtotal);
        $this->assertSame(2, $stored->rental_billing_duration);
        $this->withoutVite();
        $this->actingAs(User::findOrFail($stored->buyer_id));
        foreach (['customer.pengajuan.invoice', 'customer.pengajuan.invoice.print'] as $invoiceRoute) {
            $this->get(route($invoiceRoute, $stored))->assertOk()->assertSee('2 hari');
        }
        $this->assertSame(220000, (int) $stored->order->total);
        $this->assertSame(220000, (int) $stored->invoices()->firstOrFail()->total);
    }

    public function test_hourly_quote_matches_store_and_conflicting_booking_is_rejected(): void
    {
        $room = $this->room('jam');
        $payload = ['tipe' => 'ruangan', 'product_id' => $room->id, 'rental_start' => '2030-01-07T09:00', 'rental_end' => '2030-01-07T12:00', 'jumlah' => '99', 'jam_mulai' => '10:00', 'jam_selesai' => '11:00'];
        $quote = $this->postJson(route('customer.pengajuan.hitung'), $payload)->assertOk()->json();
        $this->assertSame(3, $quote['lines'][0]['multiplier']);
        $this->post(route('customer.pengajuan.store'), $payload)->assertRedirect()->assertSessionHasNoErrors();
        $stored = Pengajuan::firstOrFail();
        $this->assertSame($quote['subtotal'], (int) $stored->total);
        $this->assertSame(3, $stored->rental_billing_duration);
        $this->assertSame('per_jam', $stored->rental_billing_unit);
        $this->postJson(route('customer.pengajuan.hitung'), $payload)->assertUnprocessable()->assertJsonValidationErrors('jadwal');
        $this->post(route('customer.pengajuan.store'), $payload)->assertSessionHasErrors('jadwal');
        $this->assertSame(1, Pengajuan::count());
    }
}

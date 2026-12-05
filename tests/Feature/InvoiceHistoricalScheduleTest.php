<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\Pengajuan;
use App\Models\MetodePembayaran;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\User;
use App\Services\InvoiceService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Tests\TestCase;

class InvoiceHistoricalScheduleTest extends TestCase
{
    use RefreshDatabase;

    public function createApplication()
    {
        $app = require __DIR__.'/../../bootstrap/app.php';
        $app->useEnvironmentPath(sys_get_temp_dir());
        $app->make(Kernel::class)->bootstrap();
        $app['config']->set('database.default', 'sqlite');
        $app['config']->set('database.connections.sqlite', ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true]);
        return $app;
    }

    public function test_views_use_only_frozen_duration_and_jasa_schedule(): void
    {
        foreach (['ruangan', 'jasa'] as $type) {
            $request = new Pengajuan(['tipe' => $type, 'rental_start' => '2030-02-01 09:00', 'rental_end' => '2030-02-01 15:00', 'jadwal_mulai' => '2030-03-01 10:00']);
            $request->rental_billing_duration = 6;
            $request->rental_billing_unit = 'per_jam';
            $request->setRelation('buyer', null);
            $snapshot = $type === 'jasa'
                ? ['jadwal_mulai' => '2030-01-02 09:00', 'jadwal_selesai' => null]
                : ['rental_start' => '2030-01-01 09:00', 'rental_end' => '2030-01-01 12:00', 'rental_billing_duration' => 3, 'rental_billing_unit' => 'per_jam'];
            $invoice = new Invoice(['status' => 'issued', 'invoice_number' => 'INV-TEST', 'request_snapshot' => $snapshot]);
            $invoice->setRelation('pengajuan', $request);
            $invoice->setRelation('lines', new Collection);
            $invoice->setRelation('issuer', null);
            $invoice->setRelation('order', null);
            foreach (['invoices.show', 'invoices.print'] as $view) {
                $html = view($view, ['invoice' => $invoice])->render();
                $this->assertStringContainsString($type === 'jasa' ? '2030-01-02 09:00' : '3 jam', $html);
                $this->assertStringNotContainsString('6 jam', $html);
                $this->assertStringNotContainsString('2030-03-01 10:00', $html);
            }
        }
    }

    public function test_legacy_invoice_never_uses_current_schedule_or_duration(): void
    {
        $request = new Pengajuan(['tipe' => 'ruangan', 'rental_start' => '2030-02-01 09:00', 'rental_end' => '2030-02-01 12:00']);
        $request->rental_billing_duration = 3;
        $request->rental_billing_unit = 'per_jam';
        $request->setRelation('buyer', null);
        $invoice = new Invoice(['status' => 'issued', 'invoice_number' => 'INV-LEGACY']);
        $invoice->setRelation('pengajuan', $request);
        $invoice->setRelation('lines', new Collection);
        foreach (['invoices.show', 'invoices.print'] as $view) {
            $html = view($view, ['invoice' => $invoice])->render();
            $this->assertStringContainsString('Tidak tersedia', $html);
            $this->assertStringNotContainsString('3 jam', $html);
            $this->assertStringNotContainsString('2030-02-01', $html);
        }
    }

    public function test_prepare_jasa_freezes_schedule_and_rejects_changed_draft(): void
    {
        $buyer = User::factory()->customer()->create();
        $issuer = User::factory()->create(['role' => 'admin_rtpu']);
        $owner = User::factory()->create(['role' => 'admin_pengelola']);
        $category = ProductCategory::create(['name' => 'Jasa', 'slug' => 'jasa', 'is_active' => true]);
        $product = Product::create(['owner_id' => $owner->id, 'category_id' => $category->id, 'name' => 'Jasa', 'slug' => 'jasa', 'base_price' => 100, 'final_price' => 100, 'is_active' => true, 'curation_status' => 'approved']);
        $request = Pengajuan::create(['code' => 'JASA-HISTORY', 'buyer_id' => $buyer->id, 'product_id' => $product->id, 'tipe' => 'jasa', 'status' => 'Menunggu Invoice', 'jumlah' => '1', 'total' => 100, 'jadwal_mulai' => '2030-01-02 09:00', 'jadwal_selesai' => '2030-01-02 12:00']);
        $bank = MetodePembayaran::create(['nama' => 'BLU', 'tipe' => 'BLU', 'rekening' => '123', 'holder' => 'PNJ', 'aktif' => true]);
        $service = app(InvoiceService::class);
        $invoice = $service->prepareRental($request, $issuer, ['bank_id' => $bank->id, 'due_date' => now()->addDays(4)->toDateString(), 'tax_rate' => '0']);
        $this->assertSame('2030-01-02 09:00', $invoice->request_snapshot['jadwal_mulai'] ?? null);
        $request->update(['jadwal_mulai' => '2030-02-02 09:00']);
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $service->approveRental($request, $issuer);
    }
}

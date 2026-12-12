<?php

namespace Tests\Feature;

use App\Services\InvoiceService;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

class PreorderCustomerShippingTest extends SqlitePreorderBluInvoiceTest
{
    private function shippingFixture(): array
    {
        return (new \ReflectionMethod(PreorderBluInvoiceTest::class, 'requestFixture'))->invoke($this);
    }

    public function test_legacy_selection_requires_explicit_admin_input(): void
    {
        [$request, $actor, , , , $data] = $this->shippingFixture();
        $request->update(['catatan' => 'Alamat: TEST | Kota: 25979 | Kurir: JNE']);
        unset($data['shipping_courier'], $data['shipping_service']);
        try {
            app(InvoiceService::class)->preparePreorder($request, $actor, $data);
            $this->fail('Legacy shipping requires an explicit selection');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('shipping_service', $exception->errors());
        }
        $this->assertSame(0, $request->invoices()->count());
    }

    public function test_legacy_selection_uses_admin_service_and_live_rate(): void
    {
        [$request, $actor, , , , $data] = $this->shippingFixture();
        $request->update(['catatan' => 'Alamat: TEST | Kota: 25979 | Kurir: JNE']);
        $data['shipping_amount'] = 1;
        $invoice = app(InvoiceService::class)->preparePreorder($request, $actor, $data);
        $this->assertSame(25000, $invoice->shipping_amount);
    }

    public function test_unavailable_customer_service_blocks_invoice_even_if_admin_offers_valid_service(): void
    {
        [$request, $actor, , , , $data] = $this->shippingFixture();
        $request->update(['catatan' => 'Alamat: TEST | Kota: 25979 | Kurir: JNE | Layanan: YES | Ongkir: Rp 1']);
        try {
            app(InvoiceService::class)->preparePreorder($request, $actor, $data);
            $this->fail('Unavailable customer service must not silently switch');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('shipping_service', $exception->errors());
        }
        $this->assertSame(0, $request->invoices()->count());
    }

    public function test_customer_service_overrides_admin_and_uses_live_price(): void
    {
        [$request, $actor, , , , $data] = $this->shippingFixture();
        $data['shipping_service'] = 'YES';
        $data['shipping_amount'] = 1;
        $invoice = app(InvoiceService::class)->preparePreorder($request, $actor, $data);
        $this->assertSame(25000, $invoice->shipping_amount);
        Http::assertSent(fn ($http) => $http['courier'] === 'jne' && (int) $http['destination'] === 25979 && (int) $http['weight'] === 1000);
    }
}

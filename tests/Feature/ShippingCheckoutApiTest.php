<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ShippingCheckoutApiTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['services.rajaongkir.key' => 'test-only', 'services.rajaongkir.origin_city_id' => 25979]);
    }

    public function test_destination_provider_failure_is_not_an_empty_success(): void
    {
        Http::fake(['*/destination/domestic-destination*' => Http::response([], 503)]);
        $this->getJson('/api/shipping/cities')->assertStatus(503)->assertJsonPath('success', false)
            ->assertJsonPath('error', 'Daftar tujuan pengiriman tidak tersedia. Coba lagi atau hubungi pengelola.');
    }

    public function test_destination_results_preserve_provider_ids_and_deduplicate(): void
    {
        Http::fake(['*/destination/domestic-destination*' => Http::response(['data' => [['id' => 12345, 'label' => 'Contoh', 'city_name' => 'Contoh']]])]);
        $this->getJson('/api/shipping/cities')->assertOk()->assertJsonPath('cities.0.city_id', '12345')
            ->assertJsonCount(1, 'cities');
        Http::assertSentCount(9);
    }

    public function test_missing_destination_key_is_actionable_and_sends_no_request(): void
    {
        config(['services.rajaongkir.key' => null]);
        Http::fake();
        $this->getJson('/api/shipping/cities')->assertStatus(503)->assertJsonPath('error', 'Daftar tujuan belum tersedia: API key RajaOngkir belum dikonfigurasi. Hubungi pengelola.');
        Http::assertNothingSent();
    }

    public function test_destination_connection_failure_is_actionable(): void
    {
        Http::fake(['*/destination/domestic-destination*' => Http::failedConnection()]);
        $this->getJson('/api/shipping/cities')->assertStatus(503)->assertJsonPath('success', false);
    }

    public function test_malformed_destination_response_is_rejected(): void
    {
        Http::fake(['*/destination/domestic-destination*' => Http::response(['data' => [['label' => 'Contoh']]])]);
        $this->getJson('/api/shipping/cities')->assertStatus(503)->assertJsonPath('success', false);
    }

    public function test_product_weighing_less_than_100_grams_gets_provider_quote(): void
    {
        Http::fake(['*/calculate/domestic-cost' => Http::response(['data' => [['service' => 'REG', 'cost' => 25000]]])]);
        $this->postJson('/api/shipping/calculate', ['destination' => '123', 'weight' => 50, 'courier' => 'jne'])
            ->assertOk()->assertJsonPath('costs.0.costs.0.cost.0.value', 25000);
        Http::assertSent(fn ($request) => $request['weight'] === 100 && $request['destination'] === 123);
    }

    public function test_invalid_weight_is_validation_error_without_provider_call(): void
    {
        Http::fake();
        $this->postJson('/api/shipping/calculate', ['destination' => '123', 'weight' => 0, 'courier' => 'jne'])
            ->assertUnprocessable()->assertJsonValidationErrors('weight');
        Http::assertNothingSent();
    }

    public function test_provider_failure_is_distinct_from_request_validation(): void
    {
        Http::fake(['*/calculate/domestic-cost' => Http::response([], 503)]);
        $this->postJson('/api/shipping/calculate', ['destination' => '123', 'weight' => 1000, 'courier' => 'jne'])
            ->assertUnprocessable()->assertJsonPath('error', 'Tarif live RajaOngkir gagal dimuat. Coba kembali; ongkir tidak boleh diperkirakan.');
        Http::assertSentCount(1);
    }

    public function test_missing_key_never_calls_provider(): void
    {
        config(['services.rajaongkir.key' => '']);
        Http::fake();
        $this->postJson('/api/shipping/calculate', ['destination' => '123', 'weight' => 1000, 'courier' => 'jne'])
            ->assertUnprocessable()->assertJsonPath('error', 'Tarif live belum tersedia: API key RajaOngkir belum dikonfigurasi.');
        Http::assertNothingSent();
    }
}

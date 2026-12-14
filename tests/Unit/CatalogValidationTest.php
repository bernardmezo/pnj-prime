<?php

namespace Tests\Unit;

use App\Rules\IndonesianPhone;
use App\Services\CatalogPriceValidation;
use PHPUnit\Framework\TestCase;

class CatalogValidationTest extends TestCase
{
    public function test_phone_requires_thirteen_to_fifteen_ascii_digits_only(): void
    {
        $rule = new IndonesianPhone;
        foreach (['1234567890123', '12345678901234', '123456789012345'] as $value) {
            $this->assertTrue($rule->passes('phone', $value));
        }
        foreach (['123456789012', '1234567890123456', '+1234567890123', '123456 890123', '123456-890123', '1234567890123\n', 1234567890123] as $value) {
            $this->assertFalse($rule->passes('phone', $value));
        }
    }

    public function test_cost_cannot_exceed_selling_price(): void
    {
        $this->assertTrue(CatalogPriceValidation::isValid(100, 100));
        $this->assertTrue(CatalogPriceValidation::isValid(99, 100));
        $this->assertFalse(CatalogPriceValidation::isValid(101, 100));
    }
}

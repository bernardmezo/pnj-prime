<?php

namespace Tests\Unit;

use App\Services\PricingService;
use PHPUnit\Framework\TestCase;

class RentalDurationTest extends TestCase
{
    public function test_daily_duration_counts_both_calendar_dates(): void
    {
        $this->assertSame(1, PricingService::rentalDays('2027-02-01T08:00', '2027-02-01T16:00'));
        $this->assertSame(3, PricingService::rentalDays('2027-02-01T08:00', '2027-02-03T16:00'));
    }
}

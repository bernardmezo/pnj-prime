<?php

namespace Tests\Unit;

use App\Support\EventTimestamp;
use Carbon\Carbon;
use PHPUnit\Framework\TestCase;

class EventTimestampTest extends TestCase
{
    public function test_event_timestamp_is_formatted_in_wib_without_mutating_the_source(): void
    {
        $utc = Carbon::parse('2026-12-04 18:30:00', 'UTC');

        $this->assertSame('2026-12-05 01:30', EventTimestamp::format($utc, 'Y-m-d H:i'));
        $this->assertSame('2026-12-04 18:30', $utc->format('Y-m-d H:i'));
        $this->assertSame('UTC', $utc->timezoneName);
        $this->assertNull(EventTimestamp::format(null, 'Y-m-d H:i'));
    }
}

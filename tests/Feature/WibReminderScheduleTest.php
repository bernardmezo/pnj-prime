<?php

namespace Tests\Feature;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class WibReminderScheduleTest extends TestCase
{
    public function test_reminder_is_due_at_eight_wib_not_eight_utc(): void
    {
        $event = collect(app(Schedule::class)->events())->first(fn ($event) => str_contains($event->command ?? '', 'pengajuan:send-schedule-reminders'));
        $this->assertNotNull($event);
        $this->travelTo(Carbon::parse('2030-01-03 01:00:00', 'UTC'));
        $this->assertTrue($event->isDue(app()));
        $this->travelTo(Carbon::parse('2030-01-03 08:00:00', 'UTC'));
        $this->assertFalse($event->isDue(app()));
    }
}

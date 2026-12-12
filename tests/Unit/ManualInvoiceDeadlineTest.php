<?php

namespace Tests\Unit;

use App\Support\ManualInvoiceDeadline;
use Carbon\Carbon;
use PHPUnit\Framework\TestCase;

class ManualInvoiceDeadlineTest extends TestCase
{
    public function test_reminder_cutoff_is_two_hours_after_now_without_mutating_input(): void
    {
        $now = Carbon::parse('2026-12-10 12:00:00', 'Asia/Jakarta');

        $this->assertSame('2026-12-10 14:00:00', ManualInvoiceDeadline::reminderCutoff($now)->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-10 12:00:00', $now->format('Y-m-d H:i:s'));
    }

    public function test_is_within_reminder_window_matches_inclusive_two_hour_boundary(): void
    {
        $now = Carbon::parse('2026-12-10 12:00:00', 'Asia/Jakarta');

        $this->assertFalse(ManualInvoiceDeadline::isWithinReminderWindow(Carbon::parse('2026-12-10 11:59:00', 'Asia/Jakarta'), $now));
        $this->assertFalse(ManualInvoiceDeadline::isWithinReminderWindow(Carbon::parse('2026-12-10 12:00:00', 'Asia/Jakarta'), $now));
        $this->assertTrue(ManualInvoiceDeadline::isWithinReminderWindow(Carbon::parse('2026-12-10 14:00:00', 'Asia/Jakarta'), $now));
        $this->assertFalse(ManualInvoiceDeadline::isWithinReminderWindow(Carbon::parse('2026-12-10 14:00:01', 'Asia/Jakarta'), $now));
        $this->assertFalse(ManualInvoiceDeadline::isWithinReminderWindow(null, $now));
    }
}

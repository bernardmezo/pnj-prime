<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// WP-1.11: Scheduled tasks
// Disabled until gateway reconciliation and cancellation side effects are proven safe.
// Schedule::command('pengajuan:expire-unpaid --hours=72')->hourly();
Schedule::command('invoices:process-deadlines')->everyMinute()->withoutOverlapping();
Schedule::command('pengajuan:send-schedule-reminders')->dailyAt('08:00')->timezone('Asia/Jakarta')->withoutOverlapping();
Schedule::command('pengajuan:advance-rentals')->everyMinute()->withoutOverlapping();
Schedule::command('pengajuan:advance-jasa')->everyMinute()->withoutOverlapping();

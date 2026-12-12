<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\Invoice;
use App\Models\User;
use App\Notifications\ManualInvoiceReminder;
use App\Support\ManualInvoiceReminderRetry;
use Illuminate\Notifications\SendQueuedNotifications;
use PHPUnit\Framework\TestCase;

class ManualInvoiceReminderRetryTest extends TestCase
{
    public function test_accepts_real_laravel_job_and_rejects_unrelated_or_modified_payloads(): void
    {
        $buyer = new User;
        $buyer->id = 7;
        $invoice = new Invoice;
        $invoice->setDateFormat('Y-m-d H:i:s');
        $invoice->id = 9;
        $invoice->setRawAttributes(['id' => 9, 'due_at' => '2030-01-01 12:00:00']);
        $notification = new ManualInvoiceReminder($invoice);
        $notification->id = '12345678-1234-4234-8234-123456789abc';
        $notification->beforeCommit();
        $job = new SendQueuedNotifications($buyer, $notification, ['mail']);
        $command = serialize($job);
        $payload = json_encode(['displayName' => ManualInvoiceReminder::class, 'job' => 'Illuminate\\Queue\\CallQueuedHandler@call', 'data' => ['commandName' => SendQueuedNotifications::class, 'command' => $command]], JSON_THROW_ON_ERROR);
        self::assertTrue(ManualInvoiceReminderRetry::isReminderPayload($payload));
        self::assertFalse(ManualInvoiceReminderRetry::isReminderPayload(str_replace('ManualInvoiceReminder', 'ManualInvoiceRemindeX', $payload)));
        self::assertFalse(ManualInvoiceReminderRetry::isReminderPayload(json_encode(['data' => ['command' => $command]], JSON_THROW_ON_ERROR)));
        self::assertFalse(ManualInvoiceReminderRetry::isReminderPayload(str_replace('mail', 'evil', $payload)));
        $withContext = json_decode($payload, true, flags: JSON_THROW_ON_ERROR);
        $withContext['illuminate:log:context'] = ['data' => ['untrusted' => 'O:8:"stdClass":0:{}']];
        self::assertFalse(ManualInvoiceReminderRetry::isReminderPayload(json_encode($withContext, JSON_THROW_ON_ERROR)));
    }
}

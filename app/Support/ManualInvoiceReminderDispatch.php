<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Invoice;
use App\Models\User;
use App\Notifications\ManualInvoiceReminder;
use Illuminate\Database\Connection;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Queue\DatabaseQueue;
use Illuminate\Support\Str;
use LogicException;
use Throwable;

class ManualInvoiceReminderDispatch
{
    public static function enqueue(object $queue, Connection $connection, User $buyer, Invoice $invoice): void
    {
        if (! $queue instanceof DatabaseQueue || $queue->getDatabase() !== $connection || $connection->transactionLevel() < 1) {
            throw new LogicException('Manual invoice reminders require a database queue on the invoice transaction connection.');
        }

        $notification = new ManualInvoiceReminder($invoice);
        $notification->id = (string) Str::uuid();
        $notification->beforeCommit();

        foreach ($notification->via($buyer) as $channel) {
            $queue->push(new SendQueuedNotifications($buyer, clone $notification, [$channel]));
        }
    }

    public static function run(callable $dispatch, callable $release): void
    {
        try {
            $dispatch();
        } catch (Throwable $exception) {
            $release();

            throw $exception;
        }
    }
}

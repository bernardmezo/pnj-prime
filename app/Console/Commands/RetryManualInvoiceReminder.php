<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\ManualInvoiceReminderRetry;
use Illuminate\Console\Command;
use Illuminate\Queue\DatabaseQueue;
use Illuminate\Support\Facades\DB;
use Throwable;

class RetryManualInvoiceReminder extends Command
{
    protected $signature = 'invoices:retry-reminder {uuid : One failed job UUID}';

    protected $description = 'Retry one failed manual invoice reminder channel';

    public function handle(ManualInvoiceReminderRetry $retry): int
    {
        if (config('queue.failed.driver') !== 'database-uuids') {
            $this->error('The database-uuids failed-job driver is required.');

            return self::FAILURE;
        }

        try {
            $name = config('queue.default');
            $queue = app('queue')->connection($name);
            if (! $queue instanceof DatabaseQueue) {
                throw new \LogicException('A database queue is required.');
            }
            $retry->retry(DB::connection(config('queue.failed.database')), $queue, $name, config('queue.failed.table'), $this->argument('uuid'));
            $this->info('One failed reminder channel requeued; eligibility will be checked by the worker.');

            return self::SUCCESS;
        } catch (Throwable $exception) {
            report($exception);
            $this->error('Reminder retry refused or failed; no retry was committed.');

            return self::FAILURE;
        }
    }
}

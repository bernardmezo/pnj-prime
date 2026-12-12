<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Console\Commands\ProcessManualInvoiceDeadlines;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Throwable;

class ManualInvoiceDeadlineIsolationTest extends TestCase
{
    public function test_one_failed_invoice_does_not_prevent_later_invoices(): void
    {
        $command = new class extends ProcessManualInvoiceDeadlines
        {
            public array $errors = [];

            protected function reportInvoiceFailure(Throwable $exception, mixed $candidate): void
            {
                $this->errors[] = [$exception, $candidate];
            }
        };
        $seen = [];
        $failure = new RuntimeException('enqueue failed');
        $ok = $command->processCandidates([1, 2, 3], static function ($candidate) use (&$seen, $failure): void {
            $seen[] = $candidate;
            if ($candidate === 1) {
                throw $failure;
            }
        });

        self::assertSame([1, 2, 3], $seen);
        self::assertFalse($ok);
        self::assertSame([[$failure, 1]], $command->errors);
    }
}

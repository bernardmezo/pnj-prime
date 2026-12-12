<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\ManualInvoiceReminderDispatch;
use Illuminate\Database\DatabaseTransactionsManager;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class ManualInvoiceReminderDispatchTest extends TestCase
{
    public function test_durable_dispatch_enqueues_each_channel_before_commit_on_same_connection(): void
    {
        $connection = $this->createMock(\Illuminate\Database\Connection::class);
        $connection->method('transactionLevel')->willReturn(1);
        $queue = $this->createMock(\Illuminate\Queue\DatabaseQueue::class);
        $queue->method('getDatabase')->willReturn($connection);
        $jobs = [];
        $queue->method('push')->willReturnCallback(static function ($job) use (&$jobs): int {
            $jobs[] = $job;

            return count($jobs);
        });
        $buyer = new \App\Models\User;
        $invoice = new \App\Models\Invoice;

        ManualInvoiceReminderDispatch::enqueue($queue, $connection, $buyer, $invoice);

        self::assertCount(2, $jobs);
        self::assertSame(['mail'], $jobs[0]->channels);
        self::assertSame(['database'], $jobs[1]->channels);
        self::assertFalse($jobs[0]->afterCommit);
        self::assertFalse($jobs[1]->afterCommit);
    }

    public function test_rejects_a_queue_on_a_different_database_connection(): void
    {
        $connection = $this->createMock(\Illuminate\Database\Connection::class);
        $queue = $this->createMock(\Illuminate\Queue\DatabaseQueue::class);
        $queue->method('getDatabase')->willReturn($this->createMock(\Illuminate\Database\Connection::class));
        $queue->expects(self::never())->method('push');
        $this->expectException(\LogicException::class);

        ManualInvoiceReminderDispatch::enqueue($queue, $connection, new \App\Models\User, new \App\Models\Invoice);
    }

    public function test_success_does_not_release_claim(): void
    {
        $released = false;
        $dispatched = false;
        ManualInvoiceReminderDispatch::run(
            static function () use (&$dispatched): void { $dispatched = true; },
            static function () use (&$released): void { $released = true; },
        );
        self::assertTrue($dispatched);
        self::assertFalse($released);
    }

    public function test_callback_waits_for_outer_commit_and_is_discarded_on_rollback(): void
    {
        $manager = new DatabaseTransactionsManager;
        $dispatched = 0;
        $callback = static function () use (&$dispatched): void {
            ManualInvoiceReminderDispatch::run(
                static function () use (&$dispatched): void { $dispatched++; },
                static function (): void { self::fail('Unexpected release'); },
            );
        };
        $manager->begin('test', 1);
        $manager->begin('test', 2);
        $manager->addCallback($callback);
        $manager->commit('test', 2, 1);
        self::assertSame(0, $dispatched);
        $manager->commit('test', 1, 0);
        self::assertSame(1, $dispatched);
        $manager->begin('test', 1);
        $manager->addCallback($callback);
        $manager->rollback('test', 0);
        self::assertSame(1, $dispatched);
    }

    public function test_failed_dispatch_releases_claim_and_propagates_failure(): void
    {
        $released = false;
        $failure = new RuntimeException('queue unavailable');

        try {
            ManualInvoiceReminderDispatch::run(
                static function () use ($failure): void { throw $failure; },
                static function () use (&$released): void { $released = true; },
            );
            self::fail('Dispatch failure must propagate.');
        } catch (RuntimeException $exception) {
            self::assertSame($failure, $exception);
            self::assertTrue($released);
        }
    }
}

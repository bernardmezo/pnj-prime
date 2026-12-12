<?php

namespace Tests\Unit;

use App\Support\ManualInvoiceDeadline;
use Illuminate\Database\Capsule\Manager as Capsule;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ManualDeadlineGatewayEligibilityTest extends TestCase
{
    #[DataProvider('paymentStatuses')]
    public function test_any_gateway_status_blocks_deadline(string $status, bool $blocks): void
    {
        $capsule = new Capsule;
        $capsule->addConnection(['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
        $query = $capsule->getConnection()->query()->fromSub(function ($query) use ($status) {
            $query->selectRaw('? as status', [$status]);
        }, 'payments');

        $this->assertSame($blocks, ManualInvoiceDeadline::blockingGatewayPayments($query)->exists());
    }

    public static function paymentStatuses(): array
    {
        return [
            ['failed', true],
            ['expired', true],
            ['pending', true],
            ['paid', true],
            ['refunded', true],
            ['unknown', true],
        ];
    }
}

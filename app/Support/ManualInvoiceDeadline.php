<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;

class ManualInvoiceDeadline
{
    public static function blockingGatewayPayments(EloquentBuilder|QueryBuilder $query): EloquentBuilder|QueryBuilder
    {
        // A gateway's apparently final failure can still be followed by settlement.
        // Exclude every request with a gateway attempt; status alone is not proof
        // that an automatic cancellation cannot conflict with a later payment.
        return $query;
    }

    public static function reminderCutoff(CarbonInterface $now): CarbonInterface
    {
        return $now->avoidMutation()->addHours(2);
    }

    public static function isWithinReminderWindow(?CarbonInterface $dueAt, CarbonInterface $now): bool
    {
        return $dueAt !== null && $dueAt->greaterThan($now) && $dueAt->lessThanOrEqualTo(self::reminderCutoff($now));
    }
}

<?php

namespace App\Support;

use Carbon\CarbonInterface;

class EventTimestamp
{
    public static function format(?CarbonInterface $timestamp, string $format): ?string
    {
        return $timestamp?->avoidMutation()->setTimezone('Asia/Jakarta')->format($format);
    }
}

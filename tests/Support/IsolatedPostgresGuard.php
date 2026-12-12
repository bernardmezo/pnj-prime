<?php

declare(strict_types=1);

namespace Tests\Support;

use RuntimeException;

/** Pure validation only; this class does not connect or authorize database writes. */
final class IsolatedPostgresGuard
{
    /** @param array<string, mixed> $target Independently observed effective session properties. */
    public static function assertSafe(array $target): void
    {
        $schema = $target['schema'] ?? null;
        if (($target['driver'] ?? null) !== 'pgsql'
            || ($target['database'] ?? null) !== 'pnj_prime_test'
            || ($target['host'] ?? null) !== '127.0.0.1'
            || ($target['server_address'] ?? null) !== '127.0.0.1'
            || ($target['client_address'] ?? null) !== '127.0.0.1'
            || ! is_string($target['server_version'] ?? null)
            || ! preg_match('/^PostgreSQL 17(?:\.\d+)*(?: on x86_64-windows, compiled by msvc-[0-9.]+|, compiled by Visual C\+\+ build \d+), 64-bit$/D', $target['server_version'])
            || ! is_string($schema)
            || ! preg_match('/^pnj_test_[a-f0-9]{32}$/D', $schema)
            || ($target['search_path'] ?? null) !== [$schema]
            || ($target['current_schema'] ?? null) !== $schema) {
            throw new RuntimeException('Unsafe or unverified integration test target.');
        }
    }
}

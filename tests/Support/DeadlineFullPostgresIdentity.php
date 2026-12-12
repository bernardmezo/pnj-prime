<?php

declare(strict_types=1);

namespace Tests\Support;

use RuntimeException;

/**
 * Pure validation only. This is not a connection, reconnect, or write guard.
 * A future harness must obtain every field from the PDO that performs writes.
 */
final class DeadlineFullPostgresIdentity
{
    /** @param array<string, mixed> $identity */
    public static function assertSafe(array $identity, string $schema): void
    {
        if (! preg_match('/\Apnj_deadline_[a-f0-9]{32}\z/D', $schema)) {
            throw new RuntimeException('Invalid isolated schema name.');
        }

        if (($identity['driver'] ?? null) !== 'pgsql'
            || ($identity['database'] ?? null) !== 'pnj_deadline_full_test'
            || ($identity['user'] ?? null) !== 'pnj_deadline_test'
            || ($identity['server'] ?? null) !== '127.0.0.1/32'
            || ($identity['client'] ?? null) !== '127.0.0.1/32'
            || ! is_string($identity['version'] ?? null)
            || ! preg_match('/\APostgreSQL 17\..*(?:windows|mingw|visual c\+\+)/i', $identity['version'])
            || ($identity['schema'] ?? null) !== $schema
            || ($identity['schema_owner'] ?? null) !== 'pnj_deadline_test'
            || ($identity['exclusive'] ?? null) !== true
            || ($identity['production_connect'] ?? null) !== false
            || ($identity['elevated'] ?? null) !== false) {
            throw new RuntimeException('PostgreSQL identity or isolation check failed.');
        }
    }
}

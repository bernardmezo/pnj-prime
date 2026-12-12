<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Support\DeadlinePostgresIdentity;

final class DeadlinePostgresIdentityTest extends TestCase
{
    public function test_rejects_each_unsafe_identity_field(): void
    {
        $schema = 'pnj_deadline_'.str_repeat('a', 32);
        $safe = [
            'driver' => 'pgsql', 'database' => 'pnj_prime_test', 'user' => 'pnj_deadline_test',
            'server' => '127.0.0.1/32', 'client' => '127.0.0.1/32',
            'version' => 'PostgreSQL 17.5 on x86_64-windows, compiled by Visual C++',
            'schema' => $schema, 'schema_owner' => 'pnj_deadline_test',
            'exclusive' => true, 'production_connect' => false, 'elevated' => false,
        ];
        DeadlinePostgresIdentity::assertSafe($safe, $schema);
        $this->addToAssertionCount(1);

        foreach ($safe as $field => $_) {
            $bad = $safe;
            $bad[$field] = null;
            try {
                DeadlinePostgresIdentity::assertSafe($bad, $schema);
                self::fail("Accepted invalid {$field}");
            } catch (RuntimeException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_rejects_public_schema_even_when_identity_matches(): void
    {
        $this->expectException(RuntimeException::class);
        DeadlinePostgresIdentity::assertSafe([], 'public');
    }
}

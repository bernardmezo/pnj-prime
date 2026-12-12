<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Support\CatalogPostgresIdentity;

require_once __DIR__.'/../Support/CatalogPostgresIdentity.php';

final class CatalogPostgresIdentityTest extends TestCase
{
    public function test_only_catalog_database_and_fully_isolated_identity_are_accepted(): void
    {
        $schema = 'pnj_deadline_'.str_repeat('a', 32);
        $safe = [
            'driver' => 'pgsql', 'database' => 'pnj_catalog_test', 'user' => 'pnj_deadline_test',
            'server' => '127.0.0.1/32', 'client' => '127.0.0.1/32',
            'version' => 'PostgreSQL 17.5 on x86_64-windows, compiled by Visual C++',
            'schema' => $schema, 'schema_owner' => 'pnj_deadline_test',
            'exclusive' => true, 'production_connect' => false, 'elevated' => false,
        ];
        CatalogPostgresIdentity::assertSafe($safe, $schema);
        self::assertTrue(true);
        foreach ($safe as $field => $_) {
            $bad = $safe;
            $bad[$field] = $field === 'database' ? 'pnj_deadline_full_test' : null;
            try {
                CatalogPostgresIdentity::assertSafe($bad, $schema);
                self::fail("Accepted invalid {$field}");
            } catch (RuntimeException) {
                self::assertTrue(true);
            }
        }
    }
}

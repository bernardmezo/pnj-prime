<?php

declare(strict_types=1);

namespace Tests\Unit;

use PDO;
use PDOStatement;
use ReflectionMethod;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Support\DeadlinePostgresPdoGuard;

final class DeadlinePostgresPdoGuardTest extends TestCase
{
    public function test_function_check_requires_schema_usage_as_well_as_execute(): void
    {
        $statement = $this->createMock(PDOStatement::class);
        $statement->method('fetch')->willReturn(['executable_functions' => 0]);
        $pdo = $this->createMock(PDO::class);
        $pdo->expects($this->once())->method('prepare')->willReturnCallback(function (string $sql) use ($statement): PDOStatement {
            $this->assertStringContainsString("has_schema_privilege(current_user, n.oid, 'USAGE')", $sql);

            return $statement;
        });
        (new ReflectionMethod(DeadlinePostgresPdoGuard::class, 'assertNoOutsideObjectAccess'))->invoke(null, $pdo);
    }

    public function test_rejects_effective_accessible_function(): void
    {
        $statement = $this->createMock(PDOStatement::class);
        $statement->method('fetch')->willReturn(['executable_functions' => 1]);
        $pdo = $this->createMock(PDO::class);
        $pdo->method('prepare')->willReturn($statement);
        $this->expectException(RuntimeException::class);
        (new ReflectionMethod(DeadlinePostgresPdoGuard::class, 'assertNoOutsideObjectAccess'))->invoke(null, $pdo);
    }

    public function test_rejects_an_invalid_schema_before_querying(): void
    {
        $this->expectException(RuntimeException::class);
        DeadlinePostgresPdoGuard::assertSafe(new PDO('sqlite::memory:'), 'public');
    }

    public function test_rejects_non_postgresql_pdo_before_running_identity_query(): void
    {
        $this->expectException(RuntimeException::class);
        DeadlinePostgresPdoGuard::assertSafe(new PDO('sqlite::memory:'), 'pnj_deadline_'.str_repeat('a', 32));
    }
}

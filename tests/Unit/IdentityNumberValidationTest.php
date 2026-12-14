<?php

namespace Tests\Unit;

use App\Rules\NikRule;
use App\Rules\NpwpRule;
use PHPUnit\Framework\TestCase;

class IdentityNumberValidationTest extends TestCase
{
    public function test_nik_accepts_only_sixteen_digits(): void
    {
        $rule = new NikRule;
        self::assertTrue($rule->passes('nik', '0123456789012345'));
        foreach (['012345678901234', '01234567890123456', '012345678901234x', '0123456789012345-'] as $value) {
            self::assertFalse($rule->passes('nik', $value));
        }
    }

    public function test_npwp_accepts_only_fifteen_or_sixteen_digits(): void
    {
        $rule = new NpwpRule;
        foreach (['012345678901234', '0123456789012345'] as $value) {
            self::assertTrue($rule->passes('npwp', $value));
        }
        foreach (['01234567890123', '01234567890123456', '01234567890123x', '01.234.567.8-901.234'] as $value) {
            self::assertFalse($rule->passes('npwp', $value));
        }
    }
}

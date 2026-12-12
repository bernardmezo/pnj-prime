<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\Product;
use App\Models\User;
use App\Policies\ProductPolicy;
use PHPUnit\Framework\TestCase;

class CatalogCreatorRoutingTest extends TestCase
{
    public function test_approval_uses_immutable_creator_role_and_denies_unknown_legacy_products(): void
    {
        $reviewer = new class extends User {
            public function canDo(string $fitur, string $aksi = 'Lihat'): bool { return true; }
        };
        $reviewer->role = 'admin_rtpu';
        $reviewer->id = 12;
        $product = new Product(['owner_id' => 13, 'curation_status' => 'pending']);
        $product->setRelation('owner', new User(['role' => 'admin_rtpu']));
        $product->creator_role_snapshot = 'admin_pengelola';
        $policy = new ProductPolicy;

        self::assertTrue($policy->approve($reviewer, $product));
        $product->creator_role_snapshot = null;
        self::assertFalse($policy->approve($reviewer, $product));
        $product->creator_role_snapshot = 'unknown';
        self::assertFalse($policy->approve($reviewer, $product));
        $product->creator_role_snapshot = 'admin_rtpu';
        self::assertFalse($policy->approve($reviewer, $product));
        $reviewer->role = 'pimpinan_rtpu';
        self::assertTrue($policy->approve($reviewer, $product));
    }
}

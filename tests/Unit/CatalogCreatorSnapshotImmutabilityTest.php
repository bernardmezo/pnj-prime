<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\Product;
use PHPUnit\Framework\TestCase;

class CatalogCreatorSnapshotImmutabilityTest extends TestCase
{
    public function test_existing_creator_role_snapshot_cannot_be_reassigned(): void
    {
        $product = new Product(['creator_role_snapshot' => 'admin_pengelola']);
        $product->syncOriginal();
        $product->exists = true;

        $this->expectException(\LogicException::class);
        $product->creator_role_snapshot = 'admin_rtpu';
    }
}

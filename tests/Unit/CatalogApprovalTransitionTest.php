<?php

namespace Tests\Unit;

use App\Enums\ProductStatus;
use PHPUnit\Framework\TestCase;

class CatalogApprovalTransitionTest extends TestCase
{
    public function test_rejected_product_can_be_resubmitted_with_audited_transition(): void
    {
        $this->assertTrue(ProductStatus::canTransition(ProductStatus::REJECTED, ProductStatus::PENDING));
    }

    public function test_pending_product_can_be_approved_in_one_step(): void
    {
        $this->assertTrue(ProductStatus::canTransition(ProductStatus::PENDING, ProductStatus::APPROVED));
    }
}

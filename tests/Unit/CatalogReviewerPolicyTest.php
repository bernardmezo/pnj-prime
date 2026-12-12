<?php

namespace Tests\Unit;

use App\Models\Product;
use App\Models\User;
use App\Policies\ProductPolicy;
use PHPUnit\Framework\TestCase;

class CatalogReviewerPolicyTest extends TestCase
{
    public function test_owner_can_edit_approved_product_via_reapproval_path(): void
    {
        $owner = new CatalogReviewerUser(['role' => 'admin_pengelola']);
        $owner->id = 12;
        $product = new Product(['owner_id' => 12, 'curation_status' => 'approved']);
        self::assertTrue((new ProductPolicy)->update($owner, $product));
    }

    public function test_legacy_p3m_owner_can_use_standard_catalog_policy(): void
    {
        $owner = new CatalogReviewerUser(['role' => 'admin_p3m']);
        $owner->id = 12;
        $product = new Product(['owner_id' => 12, 'curation_status' => 'rejected']);
        $policy = new ProductPolicy;

        self::assertTrue($policy->viewAny($owner));
        self::assertTrue($policy->create($owner));
        self::assertTrue($policy->view($owner, $product));
        self::assertTrue($policy->update($owner, $product));
        $product->owner_id = 13;
        self::assertFalse($policy->view($owner, $product));
        self::assertFalse($policy->update($owner, $product));
    }

    public function test_rtpu_can_edit_approved_product_via_reapproval_path(): void
    {
        $rtpu = new CatalogReviewerUser(['role' => 'admin_rtpu']);
        self::assertTrue((new ProductPolicy)->update($rtpu, new Product(['curation_status' => 'approved'])));
    }

    public function test_rejected_rtpu_product_can_only_be_edited_by_its_creator(): void
    {
        $owner = new CatalogReviewerUser(['role' => 'admin_rtpu']);
        $owner->id = 12;
        $other = new CatalogReviewerUser(['role' => 'admin_rtpu']);
        $other->id = 13;
        $product = new Product(['owner_id' => 12, 'curation_status' => 'rejected']);
        $product->creator_role_snapshot = 'admin_rtpu';
        self::assertTrue((new ProductPolicy)->update($owner, $product));
        self::assertFalse((new ProductPolicy)->update($other, $product));
    }

    public function test_reviewer_depends_on_creator_role_and_not_unit(): void
    {
        $policy = new ProductPolicy;
        $rtpu = new CatalogReviewerUser(['role' => 'admin_rtpu']);
        $pimpinan = new CatalogReviewerUser(['role' => 'pimpinan_rtpu']);
        $rtpu->id = 12;
        $pimpinan->id = 13;
        foreach (['admin_pengelola', 'admin_p3m', 'admin_jurusan'] as $creatorRole) {
            $product = new Product(['owner_id' => 14, 'curation_status' => 'pending']);
            $product->creator_role_snapshot = $creatorRole;
            $product->setRelation('owner', new User(['role' => 'admin_rtpu']));
            self::assertTrue($policy->approve($rtpu, $product), $creatorRole);
            self::assertFalse($policy->approve($pimpinan, $product), $creatorRole);
        }
        $product = new Product(['owner_id' => 14, 'curation_status' => 'pending']);
        $product->creator_role_snapshot = 'admin_rtpu';
        $product->setRelation('owner', new User(['role' => 'admin_pengelola']));
        self::assertFalse($policy->approve($rtpu, $product));
        self::assertTrue($policy->approve($pimpinan, $product));
    }

    public function test_reviewer_cannot_approve_own_product_after_role_change(): void
    {
        $reviewer = new CatalogReviewerUser(['role' => 'admin_rtpu']);
        $reviewer->id = 12;
        $product = new Product(['owner_id' => '12', 'curation_status' => 'pending', 'creator_role_snapshot' => 'admin_p3m']);

        self::assertFalse((new ProductPolicy)->approve($reviewer, $product));
        self::assertFalse((new ProductPolicy)->verify($reviewer, $product));
    }

    public function test_reviewer_cannot_bypass_creator_routing_using_verify_permission(): void
    {
        $rtpu = new CatalogReviewerUser(['role' => 'admin_rtpu']);
        $product = new Product(['curation_status' => 'pending', 'creator_role_snapshot' => 'admin_rtpu']);
        self::assertFalse((new ProductPolicy)->verify($rtpu, $product));
    }
}

class CatalogReviewerUser extends User
{
    public function canDo(string $fitur, string $aksi = 'Lihat'): bool
    {
        return true;
    }
}

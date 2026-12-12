<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\Product;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class LegacyCatalogSubmissionGuardTest extends TestCase
{
    public function test_unknown_creator_cannot_be_moved_to_pending(): void
    {
        foreach ([null, 'unknown'] as $role) {
            foreach (['draft', 'rejected', 'approved'] as $status) {
                $product = new Product(['curation_status' => $status, 'creator_role_snapshot' => $role]);

                try {
                    $product->transitionTo('pending');
                    $this->fail('Unknown provenance must not enter an unreviewable queue.');
                } catch (ValidationException $exception) {
                    $this->assertArrayHasKey('creator_role_snapshot', $exception->errors());
                    $this->assertSame($status, $product->curation_status);
                    $this->assertSame($role, $product->creator_role_snapshot);
                }
            }
        }
    }
}

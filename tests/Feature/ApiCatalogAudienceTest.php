<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiCatalogAudienceTest extends TestCase
{
    use RefreshDatabase;

    private function seedCatalog(): void
    {
        $owner = User::factory()->create();
        $category = ProductCategory::create(['name' => 'Kategori', 'slug' => 'kategori', 'is_active' => true]);
        foreach (['publik', 'internal_pnj'] as $audience) {
            Product::create(['name' => $audience, 'slug' => $audience, 'owner_id' => $owner->id, 'category_id' => $category->id, 'base_price' => 100, 'final_price' => 100, 'curation_status' => 'approved', 'is_active' => true, 'target_audience' => $audience]);
        }
    }

    public function test_guest_cannot_access_internal_products(): void
    {
        $this->seedCatalog();

        $this->getJson('/api/v1/catalog')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.slug', 'publik');
        $this->getJson('/api/v1/catalog/internal_pnj')->assertForbidden();
        $this->getJson('/api/v1/catalog/publik')->assertOk();
    }

    public function test_bearer_tokens_follow_existing_civitas_policy(): void
    {
        $this->seedCatalog();
        $external = User::factory()->create(['email' => 'external@pnj.ac.id']);
        $internal = User::factory()->create(['account_origin' => 'sso_pnj']);
        $externalToken = $external->createToken('external')->plainTextToken;
        $internalToken = $internal->createToken('internal')->plainTextToken;

        $this->withToken($externalToken)->getJson('/api/v1/catalog')->assertOk()->assertJsonCount(1, 'data');
        $this->withToken($externalToken)->getJson('/api/v1/catalog/internal_pnj')->assertForbidden();
        auth()->forgetGuards();
        $this->withToken($internalToken)->getJson('/api/v1/catalog')->assertOk()->assertJsonCount(2, 'data');
        $this->withToken($internalToken)->getJson('/api/v1/catalog/internal_pnj')->assertOk()->assertJsonPath('data.slug', 'internal_pnj');
    }
}

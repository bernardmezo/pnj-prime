<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\EnsureFeatureEnabled;
use App\Http\Middleware\EnsurePermission;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RtpuOpsiReapprovalTest extends TestCase
{
    use RefreshDatabase;

    private function product(User $owner, string $status = 'approved'): Product
    {
        $category = ProductCategory::create(['name' => 'Jasa', 'slug' => 'jasa-layanan', 'is_active' => true]);

        return Product::create([
            'owner_id' => $owner->id, 'creator_role_snapshot' => 'admin_rtpu',
            'category_id' => $category->id, 'name' => 'Layanan', 'slug' => 'layanan',
            'base_price' => 100, 'final_price' => 100, 'curation_status' => $status,
            'is_active' => $status === 'approved', 'approved_by' => $status === 'approved' ? $owner->id : null,
            'approved_at' => $status === 'approved' ? now() : null,
        ]);
    }

    private function payload(string $name = 'Kursi'): array
    {
        return ['jenis' => 'addon', 'nama' => $name, 'harga' => 1000, 'satuan' => 'flat'];
    }

    public function test_approved_product_option_mutations_require_reapproval(): void
    {
        $this->withoutMiddleware([EnsureFeatureEnabled::class, EnsurePermission::class]);
        $owner = User::factory()->create(['role' => 'admin_rtpu']);
        $product = $this->product($owner);
        $this->actingAs($owner)->post(route('rtpu.opsi.store', $product), $this->payload())->assertRedirect()->assertSessionHasNoErrors();
        $product->refresh();
        $this->assertSame('pending', $product->curation_status);
        $this->assertFalse($product->is_active);
        $this->assertNull($product->approved_at);
        $this->assertNull($product->approved_by);
        $this->assertSame('Kursi', $product->opsi()->firstOrFail()->nama);
    }

    public function test_non_owner_cannot_manage_options_and_pending_product_cannot_be_changed(): void
    {
        $this->withoutMiddleware([EnsureFeatureEnabled::class, EnsurePermission::class]);
        $owner = User::factory()->create(['role' => 'admin_rtpu']);
        $other = User::factory()->create(['role' => 'admin_rtpu']);
        $product = $this->product($owner);
        $option = $product->opsi()->create($this->payload() + ['sumber' => 'admin']);
        $this->actingAs($other)->post(route('rtpu.opsi.store', $product), $this->payload('Meja'))->assertForbidden();
        $this->patch(route('rtpu.opsi.update', $option), $this->payload('Meja'))->assertForbidden();
        $this->delete(route('rtpu.opsi.destroy', $option))->assertForbidden();
        $this->actingAs($owner)->post(route('rtpu.opsi.store', $product), $this->payload('Meja'))->assertRedirect();
        $this->patch(route('rtpu.opsi.update', $option), $this->payload('Meja'))->assertForbidden();
        $this->delete(route('rtpu.opsi.destroy', $option))->assertForbidden();
        $this->assertSame('Kursi', $option->fresh()->nama);
    }

    public function test_approved_option_update_and_delete_trigger_reapproval(): void
    {
        $this->withoutMiddleware([EnsureFeatureEnabled::class, EnsurePermission::class]);
        $owner = User::factory()->create(['role' => 'admin_rtpu']);
        $product = $this->product($owner);
        $option = $product->opsi()->create($this->payload() + ['sumber' => 'admin']);
        $this->actingAs($owner)->patch(route('rtpu.opsi.update', $option), $this->payload('Meja'))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('pending', $product->fresh()->curation_status);
        $this->assertSame('Meja', $option->fresh()->nama);
        $product->update(['curation_status' => 'approved', 'is_active' => true, 'approved_at' => now(), 'approved_by' => $owner->id]);
        $this->delete(route('rtpu.opsi.destroy', $option))->assertRedirect();
        $this->assertSame('pending', $product->fresh()->curation_status);
        $this->assertFalse($product->fresh()->is_active);
        $this->assertNull($option->fresh());
    }
}

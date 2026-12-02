<?php

namespace Tests\Feature;

use App\Models\Pengajuan;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\User;
use App\Notifications\NewPengajuanSubmitted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class SubmissionReviewerNotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_submission_notifies_active_rtpu_reviewers_once(): void
    {
        $this->seed(\Database\Seeders\UsecaseSeeder::class);
        User::flushPermissionCache();
        Notification::fake();
        $buyer = User::factory()->customer()->create();
        $reviewer = User::factory()->create(['role' => 'admin_rtpu', 'is_active' => true]);
        $inactive = User::factory()->create(['role' => 'admin_rtpu', 'is_active' => false]);
        $owner = User::factory()->create(['role' => 'admin_pengelola']);
        $category = ProductCategory::create(['name' => 'Jasa', 'slug' => 'jasa-notif', 'is_active' => true]);
        $product = Product::create(['owner_id' => $owner->id, 'category_id' => $category->id, 'name' => 'Jasa', 'slug' => 'jasa-notif', 'base_price' => 100, 'final_price' => 100, 'is_active' => true, 'curation_status' => 'approved', 'target_audience' => 'publik']);

        $this->actingAs($buyer)->post(route('customer.pengajuan.store'), ['tipe' => 'jasa', 'product_id' => $product->id])->assertSessionHasNoErrors();
        $submission = Pengajuan::where('buyer_id', $buyer->id)->firstOrFail();
        Notification::assertSentToTimes($reviewer, NewPengajuanSubmitted::class, 1);
        Notification::assertSentTo($reviewer, NewPengajuanSubmitted::class, fn ($notification) => $notification->pengajuan->id === $submission->id && $notification->via($reviewer) === ['mail', 'database']);
        Notification::assertNotSentTo($inactive, NewPengajuanSubmitted::class);
        Notification::assertNotSentTo($owner, NewPengajuanSubmitted::class);
        Notification::assertNotSentTo($buyer, NewPengajuanSubmitted::class);

        $this->patch(route('customer.pengajuan.update', $submission), ['keperluan' => 'Diperbarui'])->assertSessionHasNoErrors();
        Notification::assertSentToTimes($reviewer, NewPengajuanSubmitted::class, 1);
    }

    public function test_invalid_submission_does_not_notify_reviewers(): void
    {
        $this->seed(\Database\Seeders\UsecaseSeeder::class);
        User::flushPermissionCache();
        Notification::fake();
        $buyer = User::factory()->customer()->create();
        User::factory()->create(['role' => 'admin_rtpu', 'is_active' => true]);

        $this->actingAs($buyer)->post(route('customer.pengajuan.store'), ['tipe' => 'invalid'])->assertSessionHasErrors();
        Notification::assertNothingSent();
    }
}

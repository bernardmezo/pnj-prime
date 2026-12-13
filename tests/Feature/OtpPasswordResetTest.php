<?php

namespace Tests\Feature;

use App\Models\PasswordResetOtp;
use App\Models\User;
use App\Notifications\PasswordResetOtpNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class OtpPasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_forgot_password_page_loads(): void
    {
        $response = $this->get(route('password.request'));
        $response->assertOk();
        $response->assertInertia(fn ($page) => $page->component('Auth/ForgotPassword'));
    }

    public function test_user_can_request_otp_and_otp_is_stored(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'user@test.com']);

        $response = $this->post(route('password.email'), ['email' => 'user@test.com']);
        $response->assertRedirect();
        $response->assertSessionHas('status', 'otp-sent');

        $this->assertDatabaseHas('password_reset_otps', [
            'email' => 'user@test.com',
        ]);

        Notification::assertSentTo($user, PasswordResetOtpNotification::class);
    }

    public function test_otp_expires_after_10_minutes(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'user@test.com']);

        $this->post(route('password.email'), ['email' => 'user@test.com']);

        $otp = PasswordResetOtp::where('email', 'user@test.com')->first();
        $this->assertNotNull($otp);
        $this->assertTrue($otp->expires_at->isFuture());
    }

    public function test_user_can_reset_password_with_valid_otp(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'user@test.com', 'password' => 'OldPassword123!']);

        $this->post(route('password.email'), ['email' => 'user@test.com']);
        $otp = PasswordResetOtp::where('email', 'user@test.com')->first();
        $code = Notification::sent($user, PasswordResetOtpNotification::class)->first()->otp;
        $this->post(route('password.confirm.otp'), ['email' => $user->email, 'otp' => $code]);

        $response = $this->post(route('password.store.otp'), [
            'password' => 'NewPassword123!',
            'password_confirmation' => 'NewPassword123!',
        ]);

        $response->assertRedirect(route('login'));
        $this->assertTrue(password_verify('NewPassword123!', $user->fresh()->password));
        $this->assertNotNull($otp->fresh()->used_at);
    }

    public function test_user_cannot_reset_to_the_same_password(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'user@test.com', 'password' => 'OldPassword123!']);

        $this->post(route('password.email'), ['email' => $user->email]);
        $otp = PasswordResetOtp::where('email', $user->email)->firstOrFail();
        $code = Notification::sent($user, PasswordResetOtpNotification::class)->first()->otp;
        $this->post(route('password.confirm.otp'), ['email' => $user->email, 'otp' => $code]);

        $this->post(route('password.store.otp'), [
            'password' => 'OldPassword123!',
            'password_confirmation' => 'OldPassword123!',
        ])->assertSessionHasErrors('password');

        $this->assertNull($otp->fresh()->used_at);
        $this->assertTrue(password_verify('OldPassword123!', $user->fresh()->password));
    }

    public function test_invalid_reset_grant_is_rejected_before_password_comparison(): void
    {
        $user = User::factory()->create(['password' => 'OldPassword123!']);

        $this->withSession(['password_reset_otp' => ['id' => 999999999, 'email' => $user->email]])
            ->post(route('password.store.otp'), [
                'password' => 'OldPassword123!',
                'password_confirmation' => 'OldPassword123!',
            ])->assertRedirect(route('password.request'))->assertSessionHasErrors('email')->assertSessionMissing('password_reset_otp');

        $this->assertTrue(password_verify('OldPassword123!', $user->fresh()->password));
    }

    public function test_used_reset_grant_is_rejected_before_password_comparison(): void
    {
        $user = User::factory()->create(['password' => 'OldPassword123!']);
        $otp = PasswordResetOtp::create([
            'email' => $user->email,
            'otp' => hash_hmac('sha256', '123456', config('app.key')),
            'expires_at' => now()->addMinutes(10),
            'used_at' => now(),
        ]);

        $this->withSession(['password_reset_otp' => ['id' => $otp->id, 'email' => $user->email]])
            ->post(route('password.store.otp'), [
                'password' => 'OldPassword123!',
                'password_confirmation' => 'OldPassword123!',
            ])->assertRedirect(route('password.request'))->assertSessionHasErrors('email')->assertSessionMissing('password_reset_otp');

        $this->assertTrue(password_verify('OldPassword123!', $user->fresh()->password));
    }

    public function test_invalid_otp_is_rejected(): void
    {
        $user = User::factory()->create(['email' => 'user@test.com']);

        $response = $this->post(route('password.confirm.otp'), [
            'email' => 'user@test.com',
            'otp' => '999999',
            'password' => 'new-password-123',
            'password_confirmation' => 'new-password-123',
        ]);

        $response->assertSessionHasErrors('otp');
    }

    public function test_expired_otp_is_rejected(): void
    {
        $user = User::factory()->create(['email' => 'user@test.com']);
        PasswordResetOtp::create([
            'email' => 'user@test.com',
            'otp' => hash_hmac('sha256', '123456', config('app.key')),
            'expires_at' => now()->subMinute(),
        ]);

        $response = $this->post(route('password.confirm.otp'), [
            'email' => 'user@test.com',
            'otp' => '123456',
            'password' => 'new-password-123',
            'password_confirmation' => 'new-password-123',
        ]);

        $response->assertSessionHasErrors('otp');
    }
}

<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\PasswordResetOtpNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class OtpSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_old_direct_reset_is_denied_and_success_is_one_time(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $this->post(route('password.email'), ['email' => $user->email]);
        $otp = Notification::sent($user, PasswordResetOtpNotification::class)->first()->otp;
        $record = \App\Models\PasswordResetOtp::where('email', $user->email)->firstOrFail();
        $this->assertNotSame($otp, $record->otp);
        $payload = ['email' => $user->email, 'otp' => $otp, 'password' => 'NewPassword123!', 'password_confirmation' => 'NewPassword123!'];
        $this->post(route('password.store.otp'), $payload)->assertRedirect(route('password.request'));
        $this->post(route('password.confirm.otp'), ['email' => $user->email, 'otp' => $otp])->assertRedirect(route('password.reset.otp'));
        $grant = session('password_reset_otp');
        $this->get(route('password.reset.otp'))->assertOk();
        $this->post(route('password.store.otp'), $payload)->assertRedirect(route('login'));
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('NewPassword123!', $user->fresh()->password));
        $this->withSession(['password_reset_otp' => $grant])->post(route('password.store.otp'), $payload)->assertRedirect(route('password.request'));
        $this->assertNotNull($record->fresh()->used_at);
    }

    public function test_invalid_expired_and_cross_session_attempts_fail(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $this->post(route('password.email'), ['email' => $user->email]);
        $otp = Notification::sent($user, PasswordResetOtpNotification::class)->first()->otp;
        $wrong = $otp === '000000' ? '000001' : '000000';
        $this->post(route('password.confirm.otp'), ['email' => $user->email, 'otp' => $wrong])->assertSessionHasErrors('otp');
        $this->get(route('password.reset.otp'))->assertRedirect(route('password.request'));
        $this->post(route('password.confirm.otp'), ['email' => $user->email, 'otp' => $otp])->assertRedirect(route('password.reset.otp'));
        $grant = session('password_reset_otp');
        $this->flushSession();
        $this->get(route('password.reset.otp'))->assertRedirect(route('password.request'));
        $this->travel(11)->minutes();
        $this->withSession(['password_reset_otp' => $grant])->post(route('password.store.otp'), ['password' => 'NewPassword123!', 'password_confirmation' => 'NewPassword123!'])->assertRedirect(route('password.request'));
        $this->post(route('password.confirm.otp'), ['email' => $user->email, 'otp' => $otp])->assertSessionHasErrors('otp');
    }

    public function test_verification_attempts_are_throttled(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post(route('password.confirm.otp'), ['email' => 'target@example.com', 'otp' => '123456'])->assertSessionHasErrors('otp');
        }
        $this->post(route('password.confirm.otp'), ['email' => 'target@example.com', 'otp' => '123456'])->assertStatus(429);
    }

    public function test_failover_to_log_is_rejected_before_creating_or_sending_an_otp(): void
    {
        Notification::fake();
        config(['mail.default' => 'failover']);
        $user = User::factory()->create();

        $this->post(route('password.email'), ['email' => $user->email])->assertStatus(503);
        $this->assertDatabaseMissing('password_reset_otps', ['email' => $user->email]);
        Notification::assertNothingSent();
    }

    public function test_verified_otp_does_not_appear_in_redirect(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $this->post(route('password.email'), ['email' => $user->email]);
        $otp = Notification::sent($user, PasswordResetOtpNotification::class)->first()->otp;
        $this->post(route('password.confirm.otp'), ['email' => $user->email, 'otp' => $otp])
            ->assertRedirect(route('password.reset.otp'));
    }
}

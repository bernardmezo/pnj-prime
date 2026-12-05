<?php

namespace Tests\Feature\Auth;

use App\Models\PasswordResetOtp;
use App\Models\User;
use App\Notifications\PasswordResetOtpNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_reset_password_link_screen_can_be_rendered(): void
    {
        $this->get(route('password.request'))->assertOk();
    }

    public function test_reset_password_otp_can_be_requested(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $this->post(route('password.email'), ['email' => $user->email])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'otp-sent');

        Notification::assertSentTo($user, PasswordResetOtpNotification::class);
    }

    public function test_reset_password_screen_requires_verified_otp(): void
    {
        $this->get(route('password.reset.otp'))->assertRedirect(route('password.request'));
    }

    public function test_password_can_be_reset_with_valid_otp(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $this->post(route('password.email'), ['email' => $user->email])->assertSessionHasNoErrors();
        $otp = Notification::sent($user, PasswordResetOtpNotification::class)->first()->otp;
        $record = PasswordResetOtp::where('email', $user->email)->firstOrFail();
        $this->assertNotSame($otp, $record->otp);

        $this->post(route('password.confirm.otp'), ['email' => $user->email, 'otp' => $otp])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('password.reset.otp'));
        $this->get(route('password.reset.otp'))->assertOk();
        $this->post(route('password.store.otp'), [
            'password' => 'NewPassword123!',
            'password_confirmation' => 'NewPassword123!',
        ])->assertSessionHasNoErrors()->assertRedirect(route('login'));

        $this->assertTrue(Hash::check('NewPassword123!', $user->fresh()->password));
        $this->assertNotNull($record->fresh()->used_at);
        $this->post(route('password.confirm.otp'), ['email' => $user->email, 'otp' => $otp])
            ->assertSessionHasErrors('otp');
    }
}

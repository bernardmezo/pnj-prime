<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class EmailVerificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_unverified_user_can_open_authenticated_dashboard(): void
    {
        $this->withoutVite();
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)->get(route('dashboard'))->assertOk();
    }

    public function test_email_verification_endpoints_are_not_registered(): void
    {
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)->get('/verify-email')->assertNotFound();
        $this->post('/email/verification-notification')->assertNotFound();
    }

    public function test_registration_does_not_send_email_verification_notification(): void
    {
        Notification::fake();

        $response = $this->post('/register', [
            'name' => 'Nadia Pengguna',
            'email' => 'nadia@example.test',
            'password' => 'StrongPass123!',
            'password_confirmation' => 'StrongPass123!',
            'terms' => true,
        ]);

        $response->assertRedirect(route('dashboard', absolute: false));
        Notification::assertNothingSent();

        $user = User::where('email', 'nadia@example.test')->firstOrFail();
        $this->assertTrue($user->is_active);
        $this->assertSame('active', $user->account_status);
    }
}

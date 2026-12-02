<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InternalCustomerLocalLoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_self_registration_cannot_claim_internal_status_even_with_pnj_email(): void
    {
        $this->post(route('register'), [
            'name' => 'External', 'email' => 'external@pnj.ac.id', 'password' => 'StrongPass123!',
            'password_confirmation' => 'StrongPass123!', 'terms' => true,
            'user_type' => 'civitas', 'internal_customer' => true, 'account_origin' => 'sso_pnj',
            'meta' => ['internal_customer' => true], 'role' => 'super_admin',
        ])->assertSessionHasNoErrors();

        $user = User::where('email', 'external@pnj.ac.id')->firstOrFail();
        $this->assertSame('customer', $user->role);
        $this->assertFalse($user->isCivitasPnj());
    }

    public function test_admin_can_revoke_assignment(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $user = User::factory()->create(['meta' => ['internal_customer' => true]]);
        $this->actingAs($admin)->patch(route('superadmin.users.update', $user), [
            'name' => $user->name, 'email' => $user->email, 'role' => 'customer', 'internal_customer' => false,
        ])->assertSessionHasNoErrors();
        $this->assertFalse($user->fresh()->isCivitasPnj());
    }

    public function test_non_admin_cannot_assign_internal_status(): void
    {
        $customer = User::factory()->create();
        $target = User::factory()->create();
        $this->actingAs($customer)->patch(route('superadmin.users.update', $target), [
            'name' => $target->name, 'email' => $target->email, 'role' => 'customer', 'internal_customer' => true,
        ])->assertForbidden();
        $this->assertFalse($target->fresh()->isCivitasPnj());
    }

    public function test_super_admin_can_assign_internal_customer_and_customer_can_log_in(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $this->actingAs($admin)->post(route('superadmin.users.store'), [
            'name' => 'Customer Internal', 'email' => 'internal@example.test',
            'password' => 'StrongPass123!', 'role' => 'customer', 'internal_customer' => true,
        ])->assertSessionHasNoErrors();

        $user = User::where('email', 'internal@example.test')->firstOrFail();
        $this->assertTrue($user->isCivitasPnj());
        $this->assertSame('customer', $user->role);
        auth()->logout();
        $this->post(route('login'), ['email' => $user->email, 'password' => 'StrongPass123!'])->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($user);
    }
}

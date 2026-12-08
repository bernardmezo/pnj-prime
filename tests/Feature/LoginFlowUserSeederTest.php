<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class LoginFlowUserSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_seeds_accounts_for_local_google_sso_and_pending_internal_flows(): void
    {
        $this->seed(UserSeeder::class);

        $external = User::where('email', 'customer.external@pnjprime.test')->firstOrFail();
        $google = User::where('email', 'customer.google@pnjprime.test')->firstOrFail();
        $sso = User::where('email', 'civitas.sso@pnjprime.test')->firstOrFail();
        $pending = User::where('email', 'p3m.pending@pnjprime.test')->firstOrFail();

        $this->assertTrue($external->isExternalCustomer());
        $this->assertNull($external->email_verified_at);
        $this->assertSame('local_simulation', $external->account_origin);
        $this->assertTrue($external->is_active);
        $this->assertTrue(Hash::check('password', $external->password));

        $this->assertTrue($google->isExternalCustomer());
        $this->assertSame('google', $google->account_origin);
        $this->assertSame('demo-google-oauth-customer', $google->google_id);

        $this->assertTrue($sso->isFromSso());
        $this->assertSame('civitas', $sso->user_type);
        $this->assertDatabaseMissing('tenant_profiles', ['user_id' => $sso->id]);

        $legacyCivitas = User::where('email', 'dosen@pnjprime.test')->firstOrFail();
        $this->assertTrue($legacyCivitas->isCivitasPnj());
        $this->assertSame('sso_pnj', $legacyCivitas->account_origin);
        $this->assertSame('civitas', $legacyCivitas->user_type);

        $this->assertSame('pending', $pending->account_status);
        $this->assertFalse($pending->is_active);
        $this->assertSame('admin_p3m', $pending->role);

        $this->assertDatabaseMissing('tenant_profiles', ['user_id' => $external->id]);
    }
}

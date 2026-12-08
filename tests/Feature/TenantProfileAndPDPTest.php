<?php

namespace Tests\Feature;

use App\Models\TenantProfile;
use App\Models\User;
use Database\Seeders\ProductCategorySeeder;
use Database\Seeders\SettingSeeder;
use Database\Seeders\TaxRateSeeder;
use Database\Seeders\UsecaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TenantProfileAndPDPTest extends TestCase
{
    use RefreshDatabase;

    protected User $customer;

    protected User $adminRtpu;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(ProductCategorySeeder::class);
        $this->seed(SettingSeeder::class);
        $this->seed(TaxRateSeeder::class);
        $this->seed(UsecaseSeeder::class);

        $this->customer = User::factory()->create(['role' => 'customer']);
        $this->adminRtpu = User::factory()->create(['role' => 'admin_rtpu']);
        Storage::fake('local');
    }

    public function test_customer_can_save_tenant_profile_without_admin_verification(): void
    {
        $this->actingAs($this->customer);

        $ktpFile = UploadedFile::fake()->create('ktp-direktur.jpg', 200, 'image/jpeg');

        $res = $this->post(route('customer.tenant.store'), [
            'company_name' => 'PT Solusi Riset Mandiri',
            'nik' => '3276012345678901',
            'npwp' => '01.234.567.8-901.000',
            'ktp' => $ktpFile,
        ]);
        $res->assertSessionHasNoErrors();
        $res->assertRedirect();

        $profile = TenantProfile::where('user_id', $this->customer->id)->firstOrFail();
        $this->assertSame('PT Solusi Riset Mandiri', $profile->company_name);
        $this->assertSame('3276012345678901', $profile->nik);
        $this->assertSame('01.234.567.8-901.000', $profile->npwp);
        $this->assertSame('valid', $profile->verification_status);
        $this->assertNull($profile->verified_by);
        $this->assertNull($profile->verified_at);
        $this->assertNotNull($profile->ktp_path);
        Storage::disk('local')->assertExists($profile->ktp_path);
    }

    public function test_customer_can_update_a_legacy_invalid_profile_without_admin_review(): void
    {
        $profile = TenantProfile::create([
            'user_id' => $this->customer->id,
            'company_name' => 'CV Lama',
            'verification_status' => 'invalid',
            'rejection_note' => 'Profil tidak perlu lagi menunggu review.',
            'verified_by' => $this->adminRtpu->id,
            'verified_at' => now(),
        ]);

        $this->actingAs($this->customer)
            ->post(route('customer.tenant.store'), [
                'company_name' => 'CV Diperbarui',
            ])
            ->assertSessionHasNoErrors();

        $profile->refresh();
        $this->assertSame('CV Diperbarui', $profile->company_name);
        $this->assertSame('valid', $profile->verification_status);
        $this->assertNull($profile->rejection_note);
        $this->assertNull($profile->verified_by);
        $this->assertNull($profile->verified_at);
    }

    public function test_admin_rtpu_tenant_review_routes_are_not_registered(): void
    {
        $this->assertFalse(Route::has('rtpu.tenants.index'));
        $this->assertFalse(Route::has('rtpu.tenants.verify'));
    }

    public function test_tenant_review_permissions_are_not_seeded(): void
    {
        $this->assertDatabaseMissing('fitur', ['key' => 'tenant']);
        $this->assertDatabaseMissing('permissions', ['fitur_key' => 'tenant']);
    }

    public function test_migration_automatically_validates_legacy_tenant_profiles(): void
    {
        $profile = TenantProfile::create([
            'user_id' => $this->customer->id,
            'company_name' => 'CV Lama',
            'verification_status' => 'pending',
        ]);
        $invalidProfile = TenantProfile::create([
            'user_id' => User::factory()->customer()->create()->id,
            'company_name' => 'CV Perlu Perbaikan',
            'verification_status' => 'invalid',
            'rejection_note' => 'Catatan lama',
            'verified_by' => $this->adminRtpu->id,
            'verified_at' => now(),
        ]);

        $migration = require database_path('migrations/2026_12_08_103200_auto_validate_tenant_profiles_without_admin_review.php');
        $migration->up();

        $this->assertSame('valid', $profile->fresh()->verification_status);
        $this->assertSame('valid', $invalidProfile->fresh()->verification_status);
        $this->assertNull($invalidProfile->fresh()->rejection_note);
        $this->assertNull($invalidProfile->fresh()->verified_by);
        $this->assertNull($invalidProfile->fresh()->verified_at);
    }

    public function test_external_customers_are_redirected_to_tenant_profile(): void
    {
        foreach ([
            'Masyarakat umum',
            'Industri/Perusahaan',
            'Mitra kerja sama',
            'Perguruan tinggi/lembaga lain',
        ] as $userType) {
            $customer = User::factory()->customer()->create([
                'account_origin' => 'local_simulation',
                'user_type' => $userType,
            ]);

            $this->actingAs($customer)
                ->get(route('customer.pengajuan.index'))
                ->assertRedirect(route('customer.tenant.show'));
        }
    }

    public function test_pnj_sso_customer_can_access_features_without_tenant_profile(): void
    {
        $ssoCustomer = User::factory()->customer()->create([
            'account_origin' => 'sso_pnj',
            'user_type' => 'civitas',
        ]);

        $this->actingAs($ssoCustomer)
            ->get(route('customer.pengajuan.index'))
            ->assertOk();

        $this->assertDatabaseMissing('tenant_profiles', ['user_id' => $ssoCustomer->id]);
    }

    public function test_customer_can_record_pdp_consent(): void
    {
        $this->actingAs($this->customer);

        $res = $this->post(route('customer.pdp.consent'), [
            'agreed' => true,
            'version' => 'v1.1-2026',
        ]);
        $res->assertSessionHasNoErrors();
        $res->assertRedirect();

        $this->customer->refresh();
        $this->assertNotNull($this->customer->pdp_consent_at);
        $this->assertSame('v1.1-2026', $this->customer->pdp_consent_version);
    }
}

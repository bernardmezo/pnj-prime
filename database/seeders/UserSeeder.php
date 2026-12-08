<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * UserSeeder
 *
 * Demo accounts, all with password 'password'. OAuth/SSO records simulate
 * account state only; they are not provider credentials.
 *
 * Login credentials:
 *   admin@pnjprime.test      -> admin_rtpu
 *   p3m@pnjprime.test        -> admin_p3m
 *   pimpinan@pnjprime.test   -> pimpinan_rtpu
 *   direktur@pnjprime.test   -> direktur
 *   superadmin@pnjprime.test -> super_admin
 *   dosen@pnjprime.test      -> customer (PNJ SSO civitas)
 *   mahasiswa@pnjprime.test  -> customer (PNJ SSO civitas)
 *   mitra@pnjprime.test      -> customer
 *   customer.external@pnjprime.test -> external customer; tenant profile required
 *   customer.google@pnjprime.test   -> Google-origin customer; tenant profile required
 *   civitas.sso@pnjprime.test       -> PNJ SSO customer; tenant profile skipped
 *   p3m.pending@pnjprime.test       -> internal application; inactive until approved
 */
class UserSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            ['Admin RTPU', 'admin@pnjprime.test', 'admin_rtpu', null, null],
            ['Admin P3M', 'p3m@pnjprime.test', 'admin_p3m', null, null],
            ['Pimpinan RTPU', 'pimpinan@pnjprime.test', 'pimpinan_rtpu', null, null],
            ['Direktur PNJ', 'direktur@pnjprime.test', 'direktur', null, null],
            ['Super Admin', 'superadmin@pnjprime.test', 'super_admin', null, null],
            ['Admin Pengelola Unit', 'pengelola@pnjprime.test', 'admin_pengelola', 'Jurusan Teknik Mesin PNJ', null],
            ['PT Mitra Teknologi', 'mitra@pnjprime.test', 'customer', 'PT Mitra Teknologi Indonesia', 'Industri/Perusahaan'],
        ] as [$name, $email, $role, $institution, $userType]) {
            User::updateOrCreate(
                ['email' => $email],
                [
                    'name' => $name,
                    'password' => Hash::make('password'),
                    'role' => $role,
                    'is_active' => true,
                    'account_status' => 'active',
                    'account_origin' => 'local_simulation',
                    'user_type' => $userType,
                    'institution' => $institution,
                    'email_verified_at' => now(),
                ]
            );
        }

        $this->seedLoginFlowAccounts();

        // Extra random users for realistic browsing data
        User::factory()->count(8)->customer()->create();
        User::factory()->count(3)->adminP3m()->create();
    }

    /**
     * Create stable demo accounts for the authentication branches.
     */
    private function seedLoginFlowAccounts(): void
    {
        $accounts = [
            'dosen@pnjprime.test' => [
                'name' => 'Dr. Budi Santoso',
                'role' => 'customer',
                'user_type' => 'civitas',
                'account_origin' => 'sso_pnj',
                'account_status' => 'active',
                'is_active' => true,
                'email_verified_at' => now(),
            ],
            'mahasiswa@pnjprime.test' => [
                'name' => 'Rina Mahasiswi',
                'role' => 'customer',
                'user_type' => 'civitas',
                'account_origin' => 'sso_pnj',
                'account_status' => 'active',
                'is_active' => true,
                'email_verified_at' => now(),
            ],
            'customer.external@pnjprime.test' => [
                'name' => 'Customer Eksternal Lokal',
                'role' => 'customer',
                'user_type' => 'Masyarakat umum',
                'account_origin' => 'local_simulation',
                'account_status' => 'active',
                'is_active' => true,
                'email_verified_at' => null,
            ],
            'customer.google@pnjprime.test' => [
                'name' => 'Customer Google OAuth',
                'role' => 'customer',
                'user_type' => 'Masyarakat umum',
                'account_origin' => 'google',
                'account_status' => 'active',
                'is_active' => true,
                'google_id' => 'demo-google-oauth-customer',
                'google_connected_at' => now(),
                'email_verified_at' => now(),
            ],
            'civitas.sso@pnjprime.test' => [
                'name' => 'Customer Civitas SSO PNJ',
                'role' => 'customer',
                'user_type' => 'civitas',
                'account_origin' => 'sso_pnj',
                'account_status' => 'active',
                'is_active' => true,
                'email_verified_at' => now(),
            ],
            'p3m.pending@pnjprime.test' => [
                'name' => 'Pendaftar Admin P3M',
                'role' => 'admin_p3m',
                'account_origin' => 'local_simulation',
                'account_status' => 'pending',
                'is_active' => false,
                'nip' => '1987654321',
                'jurusan' => 'Teknik Informatika dan Komputer',
                'prodi' => 'Teknik Informatika',
                'phone' => '081234567890',
                'email_verified_at' => null,
            ],
        ];

        foreach ($accounts as $email => $attributes) {
            User::updateOrCreate(
                ['email' => $email],
                array_merge($attributes, [
                    'email' => $email,
                    'password' => Hash::make('password'),
                ])
            );
        }
    }
}

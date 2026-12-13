<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/** Synthetic verification queue entries; never changes existing records. */
class DummyVerifikasiSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('Dummy seeder is restricted to local/testing environments.');
        }

        DB::transaction(function (): void {
            $owner = User::query()->where('role', 'admin_rtpu')->orderBy('id')->first();
            $category = ProductCategory::query()->whereIn('slug', ['produk-fisik', 'demo-kt-produk-fisik'])->orderBy('id')->first();
            if (! $owner || ! $category) {
                throw new RuntimeException('An existing admin_rtpu and produk-fisik category are required.');
            }

            for ($i = 1; $i <= 10; $i++) {
                $number = sprintf('%02d', $i);
                $slug = 'dummy-verifikasi-rtpu-'.$number;
                $email = 'dummy-verifikasi-jurusan-'.$number.'@example.invalid';

                $product = Product::withTrashed()->firstOrCreate(['slug' => $slug], [
                    'owner_id' => $owner->id,
                    'creator_role_snapshot' => 'admin_rtpu',
                    'category_id' => $category->id,
                    'target_audience' => 'publik',
                    'name' => 'Simulasi Verifikasi RTPU '.$number,
                    'short_description' => 'Data simulasi verifikasi, bukan penawaran nyata.',
                    'base_price' => 100000 + $i * 10000,
                    'final_price' => 100000 + $i * 10000,
                    'stock' => 10,
                    'curation_status' => 'pending',
                    'is_active' => false,
                    'meta' => ['dummy_verifikasi_seeder' => true, 'availability_status' => 'tersedia'],
                ]);
                if (($product->meta['dummy_verifikasi_seeder'] ?? false) !== true) {
                    throw new RuntimeException('Product slug collision: '.$slug);
                }

                $user = User::query()->firstOrCreate(['email' => $email], [
                    'name' => 'Simulasi Admin Jurusan '.$number,
                    'password' => Str::random(64),
                    'role' => 'admin_jurusan',
                    'account_origin' => 'local_simulation',
                    'account_status' => 'pending',
                    'is_active' => false,
                    'unit_name' => 'Unit Simulasi '.$number,
                    'meta' => ['dummy_verifikasi_seeder' => true],
                ]);
                if (($user->meta['dummy_verifikasi_seeder'] ?? false) !== true) {
                    throw new RuntimeException('User email collision: '.$email);
                }
            }
        });
    }
}

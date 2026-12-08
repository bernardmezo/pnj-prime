<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::table('tenant_profiles')
            ->whereIn('verification_status', ['pending', 'invalid'])
            ->update([
                'verification_status' => 'valid',
                'rejection_note' => null,
                'verified_by' => null,
                'verified_at' => null,
                'updated_at' => now(),
            ]);

        DB::table('permissions')->where('fitur_key', 'tenant')->delete();
        DB::table('fitur')->where('key', 'tenant')->delete();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        throw new LogicException('Tenant profiles and permissions cannot be restored to their previous review states.');
    }
};

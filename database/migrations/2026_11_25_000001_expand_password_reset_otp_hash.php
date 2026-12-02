<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Existing plaintext codes are invalidated rather than retained after upgrade.
        \Illuminate\Support\Facades\DB::table('password_reset_otps')->delete();
        Schema::table('password_reset_otps', function (Blueprint $table) {
            $table->string('otp', 64)->change();
        });
    }

    public function down(): void
    {
        // Hashes cannot be truncated safely; leave the widened column intact.
    }
};

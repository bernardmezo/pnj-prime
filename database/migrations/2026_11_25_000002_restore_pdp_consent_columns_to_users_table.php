<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'pdp_consent_at')) {
            Schema::table('users', function (Blueprint $table) {
                $table->timestamp('pdp_consent_at')->nullable();
            });
        }

        if (! Schema::hasColumn('users', 'pdp_consent_version')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('pdp_consent_version', 20)->nullable();
            });
        }
    }

    public function down(): void
    {
        // Existing consent data must not be destroyed on rollback.
    }
};

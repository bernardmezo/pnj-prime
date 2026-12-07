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
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE products DROP CONSTRAINT IF EXISTS products_curation_status_check');
            DB::statement("ALTER TABLE products ADD CONSTRAINT products_curation_status_check CHECK (curation_status IN ('draft', 'pending', 'verified', 'perlu_revisi_harga', 'counter_offer', 'approved', 'rejected'))");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE products DROP CONSTRAINT IF EXISTS products_curation_status_check');
            DB::statement("ALTER TABLE products ADD CONSTRAINT products_curation_status_check CHECK (curation_status IN ('draft', 'pending', 'verified', 'approved', 'rejected'))");
        }
    }
};

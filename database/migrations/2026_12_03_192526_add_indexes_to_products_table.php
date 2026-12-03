<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            // Composite index for catalog filtering: category + status + active
            $table->index(['category_id', 'curation_status', 'is_active'], 'products_category_status_active_index');

            // Index for owner-scoped queries (Pengelola dashboard)
            $table->index(['owner_id', 'curation_status'], 'products_owner_status_index');

            // Index for active products in catalog
            $table->index(['is_active', 'curation_status'], 'products_active_status_index');

            // Index for slug lookups (already unique, but explicit for clarity)
            // $table->index('slug'); // Already unique index from create

            // Index for approved products (public catalog)
            $table->index(['curation_status', 'is_active', 'deleted_at'], 'products_catalog_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropIndex('products_category_status_active_index');
            $table->dropIndex('products_owner_status_index');
            $table->dropIndex('products_active_status_index');
            $table->dropIndex('products_catalog_index');
        });
    }
};

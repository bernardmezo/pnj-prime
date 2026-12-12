<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CatalogTypeFilterTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'database.connections.sqlite.url' => null]);
        DB::purge('sqlite');
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());

        Schema::create('product_categories', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('slug');
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->timestamps();
        });
        Schema::create('products', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('category_id');
            $table->string('name');
            $table->string('slug');
            $table->integer('base_price')->default(0);
            $table->integer('final_price')->default(0);
            $table->boolean('is_active')->default(true);
            $table->string('curation_status');
            $table->string('target_audience');
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function test_catalog_type_filter_uses_parent_category_and_preserves_visibility_and_pagination(): void
    {
        $jasa = DB::table('product_categories')->insertGetId(['name' => 'Jasa', 'slug' => 'jasa']);
        $child = DB::table('product_categories')->insertGetId(['name' => 'Lab', 'slug' => 'lab', 'parent_id' => $jasa]);
        $produk = DB::table('product_categories')->insertGetId(['name' => 'Produk', 'slug' => 'produk']);
        foreach ([[$child, 'matched', 'publik'], [$produk, 'other', 'publik'], [$child, 'internal', 'internal_pnj']] as [$category, $slug, $audience]) {
            DB::table('products')->insert(['category_id' => $category, 'name' => $slug, 'slug' => $slug, 'curation_status' => 'approved', 'target_audience' => $audience]);
        }

        $this->getJson('/api/v1/catalog?tipe=jasa&per_page=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.slug', 'matched')
            ->assertJsonPath('meta.total', 1);
    }
}

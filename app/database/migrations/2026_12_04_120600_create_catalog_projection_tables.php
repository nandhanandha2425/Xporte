<?php

use App\Support\Database\Dialect;
use App\Support\Database\SchemaJson;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The public catalog copy (docs/plan.md §4, §5 level 1): the only product and vendor data the read-only `mp_catalog`
 * role can read. CatalogProjector (Phase 3) fills these tables from published revisions with customer prices only:
 * no vendor prices, markup, contact details or warehouse labels ever reach them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('catalog_vendors', function (Blueprint $table) {
            $table->foreignId('vendor_id')->primary()->constrained('vendors')->cascadeOnDelete();
            $table->string('slug', 140)->unique();
            $table->string('display_name', 160);
            $table->string('logo_url')->nullable();
            $table->text('logo_placeholder')->nullable();
            $table->text('description')->nullable();
            $table->string('youtube_video_id', 11)->nullable();
            $table->boolean('is_verified')->default(false);
            $table->string('business_type', 32)->nullable();
            $table->smallInteger('year_established')->nullable();
            SchemaJson::column($table, 'category_ids', '[]');
            $table->unsignedInteger('product_count')->default(0);
            $table->timestamp('published_at')->nullable();
            $table->timestamp('updated_at')->nullable();
        });

        Schema::create('catalog_products', function (Blueprint $table) {
            $table->foreignId('product_id')->primary()->constrained('products')->cascadeOnDelete();
            $table->foreignId('vendor_id')->constrained('catalog_vendors', 'vendor_id')->cascadeOnDelete();
            $table->string('slug', 180)->unique();
            $table->string('name', 200);
            $table->string('short_description', 500)->nullable();
            $table->text('description_html')->nullable();
            $table->foreignId('category_id')->nullable()->constrained('categories')->nullOnDelete();
            $table->foreignId('subcategory_id')->nullable()->constrained('categories')->nullOnDelete();
            $table->string('unit', 32);
            $table->char('country_of_origin', 2);
            $table->text('packaging_details')->nullable();
            SchemaJson::column($table, 'certifications', '[]');
            SchemaJson::column($table, 'tags', '[]');
            SchemaJson::column($table, 'specifications', '[]');
            SchemaJson::column($table, 'variants', '[]');
            SchemaJson::column($table, 'images', '[]');
            $table->string('youtube_video_id', 11)->nullable();
            SchemaJson::column($table, 'offering_types', '[]');
            $table->decimal('price_min', 14, 2)->nullable();
            $table->decimal('price_max', 14, 2)->nullable();
            $table->unsignedInteger('min_moq')->nullable();
            $table->unsignedSmallInteger('min_lead_time_days')->nullable();
            $table->boolean('sample_available')->default(false);
            $table->boolean('customization_available')->default(false);
            $table->boolean('is_featured')->default(false);
            $table->boolean('is_verified_supplier')->default(false);
            $table->boolean('in_stock')->default(false);
            $table->timestamp('published_at')->nullable();
            $table->timestamp('updated_at')->nullable();
            $table->index(['category_id', 'published_at']);
            $table->index(['subcategory_id', 'published_at']);
            $table->index(['is_featured', 'published_at']);
            $table->index('vendor_id');
        });

        // Search: a weighted tsvector with a GIN index on PostgreSQL; a FULLTEXT index on MySQL, where the query
        // side in App\Domain\Catalog\ProductSearch uses MATCH … AGAINST instead of @@ websearch_to_tsquery.
        if (Dialect::isPgsql()) {
            DB::statement(<<<'SQL'
                ALTER TABLE catalog_products ADD COLUMN search_vector tsvector GENERATED ALWAYS AS (
                    setweight(to_tsvector('simple', coalesce(name, '')), 'A')
                    || setweight(jsonb_to_tsvector('simple', tags, '["string"]'), 'B')
                    || setweight(to_tsvector('simple', coalesce(short_description, '')), 'C')
                ) STORED
                SQL);
            DB::statement('CREATE INDEX catalog_products_search_idx ON catalog_products USING gin (search_vector)');
            DB::statement('CREATE INDEX catalog_products_name_trgm_idx ON catalog_products USING gin (name gin_trgm_ops)');
            DB::statement('CREATE INDEX catalog_products_offering_types_idx ON catalog_products USING gin (offering_types)');
        } else {
            DB::statement('ALTER TABLE catalog_products ADD FULLTEXT catalog_products_search_idx (name, short_description)');
            DB::statement('CREATE INDEX catalog_products_name_idx ON catalog_products (name)');
        }

        Schema::create('catalog_product_offerings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('catalog_products', 'product_id')->cascadeOnDelete();
            $table->string('offering_type', 20);
            $table->decimal('price_min', 14, 2)->nullable();
            $table->decimal('price_max', 14, 2)->nullable();
            SchemaJson::column($table, 'price_tiers', '[]');
            $table->unsignedInteger('moq');
            $table->unsignedSmallInteger('lead_time_min_days')->nullable();
            $table->unsignedSmallInteger('lead_time_max_days')->nullable();
            $table->boolean('sample_available')->default(false);
            $table->decimal('sample_price', 14, 2)->nullable();
            $table->unsignedInteger('customization_moq')->nullable();
            SchemaJson::column($table, 'customizations', '[]');
            $table->date('available_from')->nullable();
            $table->date('estimated_delivery_date')->nullable();
            $table->text('production_specs')->nullable();
            $table->unsignedInteger('package_quantity')->nullable();
            $table->string('stock_status', 16)->nullable();
            $table->unsignedInteger('available_quantity')->nullable();
            $table->unsignedInteger('remaining_capacity')->nullable();
            $table->unsignedInteger('monthly_capacity')->nullable();
            $table->timestamp('updated_at')->nullable();
            $table->unique(['product_id', 'offering_type']);
        });
        DB::statement("ALTER TABLE catalog_product_offerings ADD CONSTRAINT catalog_product_offerings_type_check CHECK (offering_type IN ('white_labeling', 'pre_order', 'ready_to_ship'))");
        // MySQL needs the JSON default as an expression, applied after the table exists.
        SchemaJson::applyMysqlDefaults('catalog_vendors', 'category_ids', '[]');
        SchemaJson::applyMysqlDefaults('catalog_products', 'certifications', '[]');
        SchemaJson::applyMysqlDefaults('catalog_products', 'tags', '[]');
        SchemaJson::applyMysqlDefaults('catalog_products', 'specifications', '[]');
        SchemaJson::applyMysqlDefaults('catalog_products', 'variants', '[]');
        SchemaJson::applyMysqlDefaults('catalog_products', 'images', '[]');
        SchemaJson::applyMysqlDefaults('catalog_products', 'offering_types', '[]');
        SchemaJson::applyMysqlDefaults('catalog_product_offerings', 'price_tiers', '[]');
        SchemaJson::applyMysqlDefaults('catalog_product_offerings', 'customizations', '[]');

    }

    public function down(): void
    {
        Schema::dropIfExists('catalog_product_offerings');
        Schema::dropIfExists('catalog_products');
        Schema::dropIfExists('catalog_vendors');
    }
};

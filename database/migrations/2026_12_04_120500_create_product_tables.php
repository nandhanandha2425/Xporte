<?php

use App\Support\Database\Dialect;
use App\Support\Database\SchemaJson;
use App\Support\Database\SchemaSql;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Products (docs/plan.md §4, §8.2).
 *
 * `products` holds the identity that never changes between versions (slug, vendor, status). Each edit is a new
 * `product_revisions` row with a full set of child rows; the live revision is swapped in one step on approval.
 * Inventory and offering controls are live data, changed instantly without review.
 *
 * Every table carries vendor_id for row-level security (v2.1 #7). Composite foreign keys such as
 * (product_id, vendor_id) -> products (id, vendor_id) guarantee that a child row can only point at a parent owned by
 * the same vendor, because foreign key checks bypass row-level security.
 * Prices marked (I) are the vendor's internal prices; customers only ever see marked-up prices from the catalog copy.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_id')->constrained()->restrictOnDelete();
            $table->string('slug', 180)->unique();
            $table->string('status', 16)->default('draft');
            $table->unsignedBigInteger('live_revision_id')->nullable();
            $table->unsignedBigInteger('working_revision_id')->nullable();
            $table->boolean('is_featured')->default(false);
            $table->timestamp('featured_at')->nullable();
            $table->unsignedBigInteger('views_count')->default(0);
            $table->timestamp('first_published_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamp('deactivated_at')->nullable();
            $table->string('deactivation_reason', 500)->nullable();
            $table->foreignId('duplicated_from_id')->nullable()->constrained('products')->nullOnDelete();
            $table->unsignedInteger('lock_version')->default(0);
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['id', 'vendor_id']);
            $table->index(['vendor_id', 'status']);
            $table->index(['status', 'is_featured']);
        });
        DB::statement("ALTER TABLE products ADD CONSTRAINT products_status_check CHECK (status IN ('draft', 'published', 'inactive', 'archived'))");

        Schema::create('product_revisions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('vendor_id');
            $table->unsignedInteger('number');
            $table->string('state', 20)->default('draft');
            $table->foreignId('based_on_revision_id')->nullable()->constrained('product_revisions')->nullOnDelete();
            // Content
            $table->string('name', 200);
            $table->foreignId('category_id')->nullable()->constrained('categories')->restrictOnDelete();
            $table->foreignId('subcategory_id')->nullable()->constrained('categories')->restrictOnDelete();
            $table->string('short_description', 500)->nullable();
            $table->text('description')->nullable();
            $table->string('unit', 32)->default('piece');
            $table->char('country_of_origin', 2)->default('IN');
            $table->string('hsn_code', 8)->nullable();
            $table->text('packaging_details')->nullable();
            SchemaJson::column($table, 'certifications', '[]');
            SchemaJson::column($table, 'tags', '[]');
            $table->string('youtube_video_id', 11)->nullable();
            // Review
            $table->char('content_hash', 64)->nullable();
            $table->string('moderation_status', 16)->default('pending');
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_notes')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamp('superseded_at')->nullable();
            $table->timestamp('withdrawn_at')->nullable();
            $table->unsignedInteger('lock_version')->default(0);
            $table->timestamps();
            $table->foreign(['product_id', 'vendor_id'])->references(['id', 'vendor_id'])->on('products')->cascadeOnDelete();
            $table->unique(['product_id', 'number']);
            $table->unique(['id', 'vendor_id']);
            $table->index('vendor_id');
            $table->index(['state', 'submitted_at']);
        });
        DB::statement("ALTER TABLE product_revisions ADD CONSTRAINT product_revisions_state_check CHECK (state IN ('draft', 'pending_approval', 'approved', 'rejected', 'superseded', 'withdrawn'))");
        DB::statement("ALTER TABLE product_revisions ADD CONSTRAINT product_revisions_moderation_check CHECK (moderation_status IN ('pending', 'clean', 'flagged', 'cleared', 'rejected'))");
        $hsn = SchemaSql::regexPredicate('hsn_code', '^[0-9]{4,8}$');
        $youtubeId = SchemaSql::regexPredicate('youtube_video_id', '^[A-Za-z0-9_-]{11}$');
        DB::statement("ALTER TABLE product_revisions ADD CONSTRAINT product_revisions_hsn_check CHECK (hsn_code IS NULL OR $hsn)");
        DB::statement("ALTER TABLE product_revisions ADD CONSTRAINT product_revisions_youtube_check CHECK (youtube_video_id IS NULL OR $youtubeId)");
        // v2.1 #8: only one working revision per product.
        SchemaSql::partialUniqueIndex(
            'product_revisions',
            'product_revisions_one_working',
            'product_id',
            "state IN ('draft', 'pending_approval', 'rejected')",
            "state IN ('draft', 'pending_approval', 'rejected')",
        );

        Schema::table('products', function (Blueprint $table) {
            $table->foreign(['live_revision_id', 'vendor_id'])->references(['id', 'vendor_id'])->on('product_revisions')->restrictOnDelete();
            $table->foreign(['working_revision_id', 'vendor_id'])->references(['id', 'vendor_id'])->on('product_revisions')->restrictOnDelete();
        });

        Schema::create('product_revision_media', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('revision_id');
            $table->unsignedBigInteger('vendor_id');
            $table->foreignId('media_id')->constrained('media')->cascadeOnDelete();
            $table->string('collection', 32)->default('images');
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_primary')->default(false);
            $table->string('alt_text', 200)->nullable();
            $table->foreign(['revision_id', 'vendor_id'])->references(['id', 'vendor_id'])->on('product_revisions')->cascadeOnDelete();
            $table->unique(['revision_id', 'media_id']);
            $table->index('vendor_id');
            $table->index('media_id');
        });

        Schema::create('product_specifications', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('revision_id');
            $table->unsignedBigInteger('vendor_id');
            $table->string('group', 80)->nullable();
            $table->string('name', 120);
            $table->string('value', 500);
            $table->unsignedInteger('sort_order')->default(0);
            $table->foreign(['revision_id', 'vendor_id'])->references(['id', 'vendor_id'])->on('product_revisions')->cascadeOnDelete();
            $table->index(['revision_id', 'sort_order']);
            $table->index('vendor_id');
        });

        Schema::create('product_variants', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('revision_id');
            $table->unsignedBigInteger('vendor_id');
            $table->string('attribute', 80);
            SchemaJson::column($table, 'values', '[]');
            $table->unsignedInteger('sort_order')->default(0);
            $table->foreign(['revision_id', 'vendor_id'])->references(['id', 'vendor_id'])->on('product_revisions')->cascadeOnDelete();
            $table->index(['revision_id', 'sort_order']);
            $table->index('vendor_id');
        });

        Schema::create('product_offerings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('revision_id');
            $table->unsignedBigInteger('vendor_id');
            $table->string('offering_type', 20);
            $table->decimal('vendor_price_min', 14, 2)->nullable();          // (I)
            $table->decimal('vendor_price_max', 14, 2)->nullable();          // (I)
            $table->unsignedInteger('moq')->default(1);
            $table->unsignedSmallInteger('lead_time_min_days')->nullable();
            $table->unsignedSmallInteger('lead_time_max_days')->nullable();
            // White Labeling
            $table->boolean('sample_available')->default(false);
            $table->decimal('sample_vendor_price', 14, 2)->nullable();       // (I)
            $table->unsignedInteger('customization_moq')->nullable();
            // Pre-Order
            $table->date('available_from')->nullable();
            $table->date('estimated_delivery_date')->nullable();
            $table->text('production_specs')->nullable();
            // Ready to Ship
            $table->unsignedInteger('package_quantity')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->foreign(['revision_id', 'vendor_id'])->references(['id', 'vendor_id'])->on('product_revisions')->cascadeOnDelete();
            $table->unique(['revision_id', 'offering_type']);
            $table->unique(['id', 'vendor_id']);
            $table->index('vendor_id');
        });
        DB::statement("ALTER TABLE product_offerings ADD CONSTRAINT product_offerings_type_check CHECK (offering_type IN ('white_labeling', 'pre_order', 'ready_to_ship'))");
        DB::statement('ALTER TABLE product_offerings ADD CONSTRAINT product_offerings_moq_check CHECK (moq >= 1)');
        DB::statement('ALTER TABLE product_offerings ADD CONSTRAINT product_offerings_price_check CHECK (vendor_price_min IS NULL OR (vendor_price_min >= 0 AND (vendor_price_max IS NULL OR vendor_price_max >= vendor_price_min)))');
        DB::statement('ALTER TABLE product_offerings ADD CONSTRAINT product_offerings_lead_time_check CHECK (lead_time_max_days IS NULL OR lead_time_min_days IS NULL OR lead_time_max_days >= lead_time_min_days)');

        Schema::create('product_offering_price_tiers', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('offering_id');
            $table->unsignedBigInteger('vendor_id');
            $table->unsignedInteger('min_qty');
            $table->unsignedInteger('max_qty')->nullable();
            $table->decimal('vendor_unit_price', 14, 2);                     // (I)
            $table->foreign(['offering_id', 'vendor_id'])->references(['id', 'vendor_id'])->on('product_offerings')->cascadeOnDelete();
            $table->unique(['offering_id', 'min_qty']);
            $table->index('vendor_id');
        });
        DB::statement('ALTER TABLE product_offering_price_tiers ADD CONSTRAINT product_offering_price_tiers_range_check CHECK (min_qty >= 1 AND (max_qty IS NULL OR max_qty >= min_qty) AND vendor_unit_price >= 0)');

        Schema::create('product_customizations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('offering_id');
            $table->unsignedBigInteger('vendor_id');
            $table->string('kind', 16);
            $table->string('description', 500);
            $table->decimal('vendor_extra_charge', 14, 2)->nullable();       // (I)
            $table->string('charge_basis', 16)->default('per_unit');
            $table->unsignedInteger('min_qty')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->foreign(['offering_id', 'vendor_id'])->references(['id', 'vendor_id'])->on('product_offerings')->cascadeOnDelete();
            $table->index('vendor_id');
        });
        DB::statement("ALTER TABLE product_customizations ADD CONSTRAINT product_customizations_kind_check CHECK (kind IN ('logo', 'packaging', 'label', 'colour', 'material', 'other') AND charge_basis IN ('per_unit', 'per_order'))");

        // Live data: applies instantly, separately for each offering type (§4).
        Schema::create('product_inventory', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('vendor_id');
            $table->string('offering_type', 20);
            $table->string('kind', 24);
            $table->string('variant_label', 120)->nullable();
            $table->string('warehouse_label', 120)->nullable();             // (P)
            $table->unsignedInteger('quantity')->default(0);
            $table->unsignedInteger('low_stock_threshold')->nullable();
            $table->date('available_from')->nullable();
            $table->unsignedInteger('lock_version')->default(0);
            $table->timestamps();
            $table->foreign(['product_id', 'vendor_id'])->references(['id', 'vendor_id'])->on('products')->cascadeOnDelete();
            $table->index('vendor_id');
        });
        DB::statement("ALTER TABLE product_inventory ADD CONSTRAINT product_inventory_kind_check CHECK (offering_type IN ('white_labeling', 'pre_order', 'ready_to_ship') AND kind IN ('stock', 'preorder_capacity', 'production_capacity'))");
        // One inventory row per product/offering/kind/size. The key includes coalesce(variant_label, '') because
        // NULLs do not collide in a unique index on either engine.
        if (Dialect::isPgsql()) {
            DB::statement("CREATE UNIQUE INDEX product_inventory_unique_row ON product_inventory (product_id, offering_type, kind, coalesce(variant_label, ''))");
        } else {
            DB::statement("ALTER TABLE product_inventory ADD COLUMN variant_label_key VARCHAR(191) GENERATED ALWAYS AS (COALESCE(variant_label, '')) STORED");
            DB::statement('CREATE UNIQUE INDEX product_inventory_unique_row ON product_inventory (product_id, offering_type, kind, variant_label_key)');
        }

        Schema::create('product_offering_controls', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('vendor_id');
            $table->string('offering_type', 20);
            $table->boolean('is_paused')->default(false);
            $table->string('pause_reason', 500)->nullable();
            $table->timestamp('paused_at')->nullable();
            $table->foreignId('paused_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->foreign(['product_id', 'vendor_id'])->references(['id', 'vendor_id'])->on('products')->cascadeOnDelete();
            $table->unique(['product_id', 'offering_type']);
            $table->index('vendor_id');
        });
        DB::statement("ALTER TABLE product_offering_controls ADD CONSTRAINT product_offering_controls_type_check CHECK (offering_type IN ('white_labeling', 'pre_order', 'ready_to_ship'))");

        Schema::create('wishlists', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['customer_id', 'product_id']);
        });
        // MySQL needs the JSON default as an expression, applied after the table exists.
        SchemaJson::applyMysqlDefaults('product_revisions', 'certifications', '[]');
        SchemaJson::applyMysqlDefaults('product_revisions', 'tags', '[]');
        SchemaJson::applyMysqlDefaults('product_variants', 'values', '[]');

    }

    public function down(): void
    {
        Schema::dropIfExists('wishlists');
        Schema::dropIfExists('product_offering_controls');
        Schema::dropIfExists('product_inventory');
        Schema::dropIfExists('product_customizations');
        Schema::dropIfExists('product_offering_price_tiers');
        Schema::dropIfExists('product_offerings');
        Schema::dropIfExists('product_variants');
        Schema::dropIfExists('product_specifications');
        Schema::dropIfExists('product_revision_media');
        Schema::table('products', function (Blueprint $table) {
            $table->dropForeign(['live_revision_id', 'vendor_id']);
            $table->dropForeign(['working_revision_id', 'vendor_id']);
        });
        Schema::dropIfExists('product_revisions');
        Schema::dropIfExists('products');
    }
};

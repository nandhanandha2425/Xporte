<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Markup rules (docs/plan.md §7). Staff-only: vendors never see markup (v2.1 #1). The most specific active rule wins:
 * product + type, product, vendor + type, vendor, category + type, category, global + type, global.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('markup_rules', function (Blueprint $table) {
            $table->id();
            $table->string('scope', 16);
            $table->foreignId('category_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('vendor_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('offering_type', 20)->nullable();
            $table->decimal('percent', 7, 4)->default(0);
            $table->decimal('fixed_amount', 14, 2)->default(0);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['scope', 'is_active']);
        });

        DB::statement(<<<'SQL'
            ALTER TABLE markup_rules ADD CONSTRAINT markup_rules_scope_check CHECK (
                (scope = 'global' AND category_id IS NULL AND vendor_id IS NULL AND product_id IS NULL)
                OR (scope = 'category' AND category_id IS NOT NULL AND vendor_id IS NULL AND product_id IS NULL)
                OR (scope = 'vendor' AND vendor_id IS NOT NULL AND category_id IS NULL AND product_id IS NULL)
                OR (scope = 'product' AND product_id IS NOT NULL AND category_id IS NULL AND vendor_id IS NULL)
            )
            SQL);
        DB::statement("ALTER TABLE markup_rules ADD CONSTRAINT markup_rules_values_check CHECK (percent >= 0 AND percent <= 1000 AND fixed_amount >= 0 AND (offering_type IS NULL OR offering_type IN ('white_labeling', 'pre_order', 'ready_to_ship')) AND (ends_at IS NULL OR starts_at IS NULL OR ends_at > starts_at))");
    }

    public function down(): void
    {
        Schema::dropIfExists('markup_rules');
    }
};

<?php

use App\Support\Database\Dialect;
use App\Support\Database\SchemaSql;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Two-level product categories with default GST rate and HSN code (docs/plan.md §4, §7). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('categories')->restrictOnDelete();
            $table->string('name', 120);
            $table->string('slug', 140)->unique();
            $table->text('description')->nullable();
            $table->string('icon', 64)->nullable();
            $table->string('image_path')->nullable();
            $table->integer('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->boolean('is_featured')->default(false);
            $table->decimal('default_gst_rate', 5, 2)->nullable();
            $table->string('default_hsn_code', 8)->nullable();
            $table->string('seo_title', 160)->nullable();
            $table->string('seo_description', 320)->nullable();
            $table->timestamps();
            $table->index(['parent_id', 'is_active', 'sort_order']);
        });

        $hsn = SchemaSql::regexPredicate('default_hsn_code', '^[0-9]{4,8}$');
        DB::statement("ALTER TABLE categories ADD CONSTRAINT categories_hsn_check CHECK (default_hsn_code IS NULL OR $hsn)");
        DB::statement('ALTER TABLE categories ADD CONSTRAINT categories_gst_rate_check CHECK (default_gst_rate IS NULL OR default_gst_rate BETWEEN 0 AND 100)');
        // A category cannot be its own parent.
        //
        // PostgreSQL expresses this as a CHECK with `IS DISTINCT FROM`. MySQL refuses both alternatives available
        // to us: a CHECK may not name an auto-increment column (error 3818), and CREATE TRIGGER needs the SUPER
        // privilege, which shared hosting does not grant (error 1419). The rule therefore lives in the Category
        // model (App\Models\Category::booted) on MySQL, and stays a database constraint on PostgreSQL.
        if (Dialect::isPgsql()) {
            DB::statement('ALTER TABLE categories ADD CONSTRAINT categories_not_own_parent CHECK (parent_id IS DISTINCT FROM id)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('categories');
    }
};

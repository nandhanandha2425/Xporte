<?php

use App\Support\Database\SchemaJson;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Filterable product attributes (material, fabric, fit, season…).
 *
 * - `categories.filter_attributes`: the filters a top-level category offers, as [{key, label, options[]}], edited by
 *   admins. Subcategories use their parent's list.
 * - `catalog_products.attributes`: every specification and variant of a published product as {key: [lowercase
 *   values]}, so the listing can filter on them. It does not depend on the category definitions, so editing a
 *   category never leaves product data out of date. Filled by the catalog projector (`catalog:rebuild` for existing rows).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('categories', function (Blueprint $table): void {
            $table->json('filter_attributes')->nullable();
        });

        Schema::table('catalog_products', function (Blueprint $table): void {
            SchemaJson::column($table, 'attributes', '{}');
        });
        SchemaJson::applyMysqlDefaults('catalog_products', 'attributes', '{}');
    }

    public function down(): void
    {
        Schema::table('catalog_products', fn (Blueprint $table) => $table->dropColumn('attributes'));
        Schema::table('categories', fn (Blueprint $table) => $table->dropColumn('filter_attributes'));
    }
};

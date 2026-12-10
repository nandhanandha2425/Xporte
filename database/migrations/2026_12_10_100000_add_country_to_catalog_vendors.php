<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The supplier's country (two-letter code) for supplier cards. Only the country is copied to the public catalog;
 * the address, city and postcode stay in the private vendor record. Existing rows are filled by `catalog:rebuild`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('catalog_vendors', function (Blueprint $table): void {
            $table->char('country_code', 2)->nullable()->after('year_established');
        });
    }

    public function down(): void
    {
        Schema::table('catalog_vendors', function (Blueprint $table): void {
            $table->dropColumn('country_code');
        });
    }
};

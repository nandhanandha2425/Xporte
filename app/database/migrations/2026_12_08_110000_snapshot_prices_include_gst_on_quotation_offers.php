<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quotation_offers', function (Blueprint $table): void {
            $table->boolean('prices_include_gst')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('quotation_offers', function (Blueprint $table): void {
            $table->dropColumn('prices_include_gst');
        });
    }
};

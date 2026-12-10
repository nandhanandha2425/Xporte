<?php

use App\Support\Database\SchemaJson;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('catalog_vendors', function (Blueprint $table): void {
            SchemaJson::column($table, 'showroom_images');
        });
    }

    public function down(): void
    {
        Schema::table('catalog_vendors', function (Blueprint $table): void {
            $table->dropColumn('showroom_images');
        });
    }
};

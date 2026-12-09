<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_inventory', function (Blueprint $table): void {
            $table->index('low_notice_on', 'product_inventory_low_notice_idx');
        });

        Schema::table('quotations', function (Blueprint $table): void {
            $table->index(['ip_hash', 'created_at'], 'quotations_ip_hash_idx');
        });
    }

    public function down(): void
    {
        Schema::table('quotations', function (Blueprint $table): void {
            $table->dropIndex('quotations_ip_hash_idx');
        });

        Schema::table('product_inventory', function (Blueprint $table): void {
            $table->dropIndex('product_inventory_low_notice_idx');
        });
    }
};

<?php

use App\Support\Database\RowLevelSecurity as Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_inventory', function (Blueprint $table): void {
            $table->date('low_notice_on')->nullable();
        });

        Rls::guardColumns('product_inventory', ['low_notice_on'], ['low_notice_on']);
    }

    public function down(): void
    {
        DB::statement('DROP TRIGGER product_inventory_guard_insert ON product_inventory');
        DB::statement('DROP TRIGGER product_inventory_guard_update ON product_inventory');

        Schema::table('product_inventory', function (Blueprint $table): void {
            $table->dropColumn('low_notice_on');
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Media owners for row-level security (docs/plan.md v2.1 #7): vendor-owned files carry vendor_id, customer uploads
 * carry customer_id, and files without either (offer PDFs, admin uploads) are visible to staff only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('media', function (Blueprint $table) {
            $table->foreignId('vendor_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->string('moderation_status', 16)->default('pending');
            $table->index('vendor_id');
            $table->index('customer_id');
        });
        DB::statement('ALTER TABLE media ADD CONSTRAINT media_single_owner_check CHECK (vendor_id IS NULL OR customer_id IS NULL)');
        DB::statement("ALTER TABLE media ADD CONSTRAINT media_moderation_check CHECK (moderation_status IN ('pending', 'clean', 'flagged', 'cleared', 'rejected'))");
    }

    public function down(): void
    {
        Schema::table('media', function (Blueprint $table) {
            $table->dropConstrainedForeignId('vendor_id');
            $table->dropConstrainedForeignId('customer_id');
            $table->dropColumn('moderation_status');
        });
    }
};

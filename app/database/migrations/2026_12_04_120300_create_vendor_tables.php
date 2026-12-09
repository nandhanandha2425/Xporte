<?php

use App\Support\Database\SchemaJson;
use App\Support\Database\SchemaSql;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Vendors (docs/plan.md §4, §8.1). Public profile fields are shown on supplier pages; the contact fields (P) are
 * never shown to customers (v2.1 #9). Changes to public fields wait in pending_changes until an admin reviews them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vendors', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 140)->unique();
            // Public profile
            $table->string('company_name', 160);
            $table->string('business_type', 32)->nullable();
            $table->text('description')->nullable();
            $table->smallInteger('year_established')->nullable();
            $table->string('youtube_video_id', 11)->nullable();
            // Private contact details (P)
            $table->string('owner_name', 120)->nullable();
            $table->string('business_email')->nullable();
            $table->string('mobile', 20)->nullable();
            $table->string('whatsapp', 20)->nullable();
            $table->string('address_line1')->nullable();
            $table->string('address_line2')->nullable();
            $table->string('city', 80)->nullable();
            $table->string('state_code', 2)->nullable();
            $table->string('pincode', 10)->nullable();
            $table->char('country_code', 2)->default('IN');
            $table->string('gstin', 15)->nullable();
            // Workflow
            $table->string('status', 16)->default('draft');
            $table->string('source', 16)->default('self_registered');
            $table->text('rejection_reason')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('suspended_at')->nullable();
            $table->string('suspension_reason', 500)->nullable();
            $table->timestamp('invited_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            SchemaJson::column($table, 'pending_changes', null);
            $table->timestamp('pending_changes_submitted_at')->nullable();
            $table->unsignedInteger('lock_version')->default(0);
            $table->timestamps();
            $table->index('status');
        });

        DB::statement("ALTER TABLE vendors ADD CONSTRAINT vendors_status_check CHECK (status IN ('draft', 'pending', 'approved', 'rejected', 'suspended'))");
        DB::statement("ALTER TABLE vendors ADD CONSTRAINT vendors_source_check CHECK (source IN ('self_registered', 'admin_created'))");
        $youtubeId = SchemaSql::regexPredicate('youtube_video_id', '^[A-Za-z0-9_-]{11}$');
        $gstin = SchemaSql::regexPredicate('gstin', '^[0-9]{2}[A-Z0-9]{13}$');
        DB::statement("ALTER TABLE vendors ADD CONSTRAINT vendors_youtube_check CHECK (youtube_video_id IS NULL OR $youtubeId)");
        DB::statement("ALTER TABLE vendors ADD CONSTRAINT vendors_gstin_check CHECK (gstin IS NULL OR $gstin)");

        Schema::table('users', function (Blueprint $table) {
            $table->foreign('vendor_id')->references('id')->on('vendors')->restrictOnDelete();
        });

        Schema::create('category_vendor', function (Blueprint $table) {
            $table->foreignId('vendor_id')->constrained()->cascadeOnDelete();
            $table->foreignId('category_id')->constrained()->cascadeOnDelete();
            $table->primary(['vendor_id', 'category_id']);
            $table->index('category_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('category_vendor');
        Schema::table('users', fn (Blueprint $table) => $table->dropForeign(['vendor_id']));
        Schema::dropIfExists('vendors');
    }
};

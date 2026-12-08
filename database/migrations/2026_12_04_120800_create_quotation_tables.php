<?php

use App\Support\Database\Dialect;
use App\Support\Database\SchemaJson;
use App\Support\Database\SchemaSql;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Quotations (docs/plan.md §4, §8.3–8.5, v2.1 #2, #5, #6, #8).
 *
 * Customer-side tables carry customer_id (NULL until a guest verifies their email), kept in step with the quotation
 * by composite foreign keys with ON UPDATE CASCADE. Vendor-side tables carry vendor_id and hold only vendor-safe
 * snapshots: a vendor never reads `quotations` itself, only `vendor_quotation_briefs` (created with the row-level
 * security policies). Columns marked (I) are internal and never shown to customers or vendors.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quotations', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->nullable()->unique();
            $table->foreignId('customer_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('status', 24)->default('pending_verification');
            $table->string('source', 16);
            // Contact snapshot
            $table->string('contact_name', 120);
            $table->string('contact_company', 160)->nullable();
            $table->string('contact_email');
            $table->string('contact_phone', 20)->nullable();
            $table->string('contact_gstin', 15)->nullable();
            // Delivery and requirements
            $table->string('delivery_city', 80)->nullable();
            $table->string('delivery_state_code', 2)->nullable();
            $table->string('delivery_pincode', 10)->nullable();
            $table->char('delivery_country_code', 2)->default('IN');
            $table->date('expected_by')->nullable();
            $table->text('requirements')->nullable();
            $table->decimal('target_budget', 14, 2)->nullable();             // (I) from vendors
            $table->char('currency', 3)->default('INR');
            // Admin tracking
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('priority', 8)->default('normal');
            $table->timestamp('next_follow_up_at')->nullable();
            $table->smallInteger('spam_score')->default(0);
            $table->boolean('flagged_spam')->default(false);
            $table->char('ip_hash', 64)->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->string('close_reason', 500)->nullable();
            $table->unsignedBigInteger('accepted_offer_id')->nullable();
            $table->unsignedInteger('lock_version')->default(0);
            $table->timestamps();
            $table->unique(['id', 'customer_id']);
            $table->index(['status', 'created_at']);
            $table->index(['owner_id', 'status']);
            $table->index('next_follow_up_at');
            $table->index('customer_id');
        });
        SchemaSql::lowerIndex('quotations', 'quotations_contact_email_idx', 'contact_email');
        DB::statement("ALTER TABLE quotations ADD CONSTRAINT quotations_status_check CHECK (status IN ('pending_verification', 'new', 'under_review', 'assigned_to_vendor', 'vendor_responded', 'quote_sent', 'negotiation', 'accepted', 'rejected', 'completed', 'cancelled', 'expired'))");
        DB::statement("ALTER TABLE quotations ADD CONSTRAINT quotations_source_check CHECK (source IN ('guest', 'customer', 'admin') AND priority IN ('low', 'normal', 'high', 'urgent'))");
        DB::statement("ALTER TABLE quotations ADD CONSTRAINT quotations_verified_check CHECK (status = 'pending_verification' OR (code IS NOT NULL AND customer_id IS NOT NULL))");
        // Codes QT-1001, QT-1002, ... are taken only once the email is verified (§4).
        // Human-readable quotation numbers. PostgreSQL owns a real sequence; MySQL has none, so the counter row in
        // `sequences` is seeded here and App\Support\Database\SequenceGenerator increments it under a row lock.
        if (Dialect::isPgsql()) {
            DB::statement('CREATE SEQUENCE quotation_code_seq START WITH 1001 OWNED BY quotations.code');
        } else {
            DB::table('sequences')->insertOrIgnore(['name' => 'quotation_code_seq', 'value' => 1000, 'created_at' => now(), 'updated_at' => now()]);
        }

        Schema::create('quotation_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quotation_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('product_revision_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('category_id')->nullable()->constrained()->nullOnDelete();
            $table->string('product_name', 200);
            $table->string('offering_type', 20)->nullable();
            $table->text('variant_notes')->nullable();
            $table->unsignedInteger('quantity');
            $table->string('unit', 32);
            $table->text('notes')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->foreign(['quotation_id', 'customer_id'])->references(['id', 'customer_id'])->on('quotations')->cascadeOnUpdate()->cascadeOnDelete();
            $table->index('customer_id');
        });
        DB::statement('ALTER TABLE quotation_items ADD CONSTRAINT quotation_items_quantity_check CHECK (quantity >= 1)');

        Schema::create('quotation_vendor_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quotation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('vendor_id')->constrained()->restrictOnDelete();
            $table->string('status', 16)->default('pending');
            // Vendor-safe snapshot: no customer identity (§5 mediation)
            $table->string('quotation_code', 20);
            $table->string('delivery_city', 80)->nullable();
            $table->string('delivery_state_code', 2)->nullable();
            $table->char('delivery_country_code', 2)->default('IN');
            $table->date('expected_by')->nullable();
            $table->boolean('share_budget')->default(false);
            $table->decimal('shared_budget', 14, 2)->nullable();
            $table->char('currency', 3)->default('INR');
            $table->text('brief');
            // Deadlines and progress
            $table->timestamp('respond_by');
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('assigned_at');
            $table->timestamp('reminded_at')->nullable();
            $table->timestamp('overdue_notified_at')->nullable();
            $table->unsignedSmallInteger('extended_count')->default(0);
            $table->timestamp('responded_at')->nullable();
            $table->boolean('responded_late')->default(false);
            $table->timestamp('declined_at')->nullable();
            $table->string('decline_reason', 500)->nullable();
            $table->timestamp('withdrawn_at')->nullable();
            $table->string('withdraw_reason', 500)->nullable();
            $table->unsignedInteger('lock_version')->default(0);
            $table->timestamps();
            $table->unique(['quotation_id', 'vendor_id']);                  // v2.1 #8
            $table->unique(['id', 'vendor_id']);
            $table->index(['vendor_id', 'status']);
            $table->index(['status', 'respond_by']);
        });
        DB::statement("ALTER TABLE quotation_vendor_requests ADD CONSTRAINT quotation_vendor_requests_status_check CHECK (status IN ('pending', 'responded', 'declined', 'withdrawn', 'overdue'))");
        DB::statement('ALTER TABLE quotation_vendor_requests ADD CONSTRAINT quotation_vendor_requests_budget_check CHECK (shared_budget IS NULL OR share_budget)');

        Schema::create('quotation_vendor_request_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('request_id');
            $table->unsignedBigInteger('vendor_id');
            $table->foreignId('quotation_item_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('product_id')->nullable();
            $table->string('product_name', 200);
            $table->string('offering_type', 20)->nullable();
            $table->text('variant_notes')->nullable();
            $table->unsignedInteger('quantity');
            $table->string('unit', 32);
            $table->unsignedInteger('sort_order')->default(0);
            $table->foreign(['request_id', 'vendor_id'])->references(['id', 'vendor_id'])->on('quotation_vendor_requests')->cascadeOnDelete();
            // A request item may only name a product of the vendor it was sent to.
            $table->foreign(['product_id', 'vendor_id'])->references(['id', 'vendor_id'])->on('products')->restrictOnDelete();
            // Named explicitly: MySQL rejects identifiers longer than 64 characters, and the generated name for
            // these two columns is 66.
            $table->unique(['request_id', 'quotation_item_id'], 'quotation_request_item_unique');
            $table->unique(['id', 'vendor_id']);
            $table->index('vendor_id');
        });

        Schema::create('quotation_vendor_request_media', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('request_id');
            $table->unsignedBigInteger('vendor_id');
            $table->foreignId('media_id')->constrained('media')->cascadeOnDelete();
            $table->foreignId('shared_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('shared_at');
            $table->foreign(['request_id', 'vendor_id'])->references(['id', 'vendor_id'])->on('quotation_vendor_requests')->cascadeOnDelete();
            $table->unique(['request_id', 'media_id']);
            $table->index('vendor_id');
        });

        Schema::create('quotation_responses', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('request_id');
            $table->unsignedBigInteger('vendor_id');
            $table->unsignedSmallInteger('version')->default(1);
            $table->boolean('is_current')->default(true);
            $table->unsignedInteger('moq')->nullable();
            $table->unsignedSmallInteger('lead_time_min_days')->nullable();
            $table->unsignedSmallInteger('lead_time_max_days')->nullable();
            $table->date('valid_until');
            $table->decimal('shipping_cost', 14, 2)->nullable();             // (I)
            $table->text('payment_terms')->nullable();
            $table->text('delivery_terms')->nullable();
            $table->text('notes')->nullable();
            $table->boolean('entered_by_admin')->default(false);
            $table->foreignId('entered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('is_late')->default(false);
            $table->timestamp('submitted_at');
            $table->unsignedInteger('lock_version')->default(0);
            $table->timestamps();
            $table->foreign(['request_id', 'vendor_id'])->references(['id', 'vendor_id'])->on('quotation_vendor_requests')->cascadeOnDelete();
            $table->unique(['request_id', 'version']);
            $table->unique(['id', 'vendor_id']);
            $table->index('vendor_id');
        });
        SchemaSql::partialUniqueIndex('quotation_responses', 'quotation_responses_one_current', 'request_id', 'is_current', 'is_current');

        Schema::create('quotation_response_lines', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('response_id');
            $table->unsignedBigInteger('vendor_id');
            $table->unsignedBigInteger('request_item_id');
            $table->decimal('unit_price', 14, 2);                            // (I)
            SchemaJson::column($table, 'price_tiers', '[]');                     // (I)
            $table->unsignedInteger('moq')->nullable();
            $table->unsignedSmallInteger('lead_time_days')->nullable();
            $table->text('notes')->nullable();
            $table->foreign(['response_id', 'vendor_id'])->references(['id', 'vendor_id'])->on('quotation_responses')->cascadeOnDelete();
            $table->foreign(['request_item_id', 'vendor_id'])->references(['id', 'vendor_id'])->on('quotation_vendor_request_items')->cascadeOnDelete();
            $table->unique(['response_id', 'request_item_id']);
            $table->index('vendor_id');
        });
        DB::statement('ALTER TABLE quotation_response_lines ADD CONSTRAINT quotation_response_lines_price_check CHECK (unit_price >= 0)');

        Schema::create('quotation_offers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quotation_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->unsignedSmallInteger('revision');
            $table->string('number', 24)->unique();
            $table->string('status', 16)->default('draft');
            // Tax (v2.1 #3)
            $table->string('place_of_supply_state_code', 2)->nullable();
            $table->string('tax_treatment', 20)->nullable();
            $table->text('tax_basis')->nullable();
            $table->boolean('tax_overridden')->default(false);
            $table->text('tax_override_reason')->nullable();
            $table->string('supplier_gstin', 15)->nullable();
            SchemaJson::column($table, 'bill_to', null);
            SchemaJson::column($table, 'ship_to', null);
            // Totals
            foreach (['subtotal', 'taxable_value', 'cgst_amount', 'sgst_amount', 'utgst_amount', 'igst_amount', 'round_off', 'grand_total'] as $amount) {
                $table->decimal($amount, 14, 2)->default(0);
            }
            $table->text('amount_in_words')->nullable();
            $table->char('currency', 3)->default('INR');
            // Terms
            $table->date('valid_until')->nullable();
            $table->string('lead_time_text', 200)->nullable();
            foreach (['payment_terms', 'delivery_terms', 'warranty_terms', 'packaging_terms', 'other_terms', 'standard_terms_snapshot', 'customer_notes'] as $terms) {
                $table->text($terms)->nullable();
            }
            $table->decimal('total_vendor_cost', 14, 2)->nullable();         // (I)
            $table->decimal('margin_amount', 14, 2)->nullable();             // (I)
            // Records
            $table->foreignId('pdf_media_id')->nullable()->constrained('media')->nullOnDelete();
            $table->char('pdf_sha256', 64)->nullable();
            $table->char('verification_token_hash', 64)->nullable()->unique();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
            foreach (['sent_at', 'responded_at', 'accepted_at', 'rejected_at', 'expired_at', 'withdrawn_at', 'superseded_at'] as $moment) {
                $table->timestamp($moment)->nullable();
            }
            $table->text('customer_response_note')->nullable();
            $table->unsignedInteger('lock_version')->default(0);
            $table->timestamps();
            $table->foreign(['quotation_id', 'customer_id'])->references(['id', 'customer_id'])->on('quotations')->cascadeOnUpdate()->cascadeOnDelete();
            $table->unique(['quotation_id', 'revision']);                   // v2.1 #8
            $table->unique(['id', 'customer_id']);
            $table->index('customer_id');
            $table->index(['status', 'valid_until']);
        });
        DB::statement("ALTER TABLE quotation_offers ADD CONSTRAINT quotation_offers_status_check CHECK (status IN ('draft', 'sent', 'superseded', 'accepted', 'rejected', 'expired', 'withdrawn'))");
        DB::statement("ALTER TABLE quotation_offers ADD CONSTRAINT quotation_offers_tax_check CHECK (tax_treatment IS NULL OR tax_treatment IN ('intra_state', 'intra_state_ut', 'inter_state', 'export_with_igst', 'export_lut', 'sez_with_igst', 'sez_lut', 'exempt'))");
        DB::statement('ALTER TABLE quotation_offers ADD CONSTRAINT quotation_offers_override_reason_check CHECK (NOT tax_overridden OR tax_override_reason IS NOT NULL)');
        // v2.1 #8: only one sent offer per quotation at a time.
        SchemaSql::partialUniqueIndex('quotation_offers', 'quotation_offers_one_sent', 'quotation_id', "status = 'sent'", "status = 'sent'");

        Schema::table('quotations', function (Blueprint $table) {
            $table->foreign('accepted_offer_id')->references('id')->on('quotation_offers')->nullOnDelete();
        });

        Schema::create('quotation_offer_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('offer_id')->constrained('quotation_offers')->cascadeOnDelete();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->foreignId('quotation_item_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('response_line_id')->nullable()->constrained('quotation_response_lines')->nullOnDelete();
            $table->foreignId('supplier_vendor_id')->nullable()->constrained('vendors')->restrictOnDelete(); // (I)
            $table->string('description', 500);
            $table->string('offering_type', 20)->nullable();
            $table->string('hsn_code', 8)->nullable();
            $table->unsignedInteger('quantity');
            $table->string('unit', 32);
            $table->decimal('vendor_unit_cost', 14, 2)->nullable();          // (I)
            $table->decimal('markup_percent', 7, 4)->nullable();             // (I)
            $table->decimal('markup_fixed', 14, 2)->nullable();              // (I)
            $table->decimal('customer_unit_price', 14, 2);
            $table->boolean('price_overridden')->default(false);
            $table->text('override_reason')->nullable();
            $table->text('moq_override_reason')->nullable();
            $table->decimal('gst_rate', 5, 2)->default(0);
            $table->decimal('line_total', 14, 2);
            $table->unsignedInteger('sort_order')->default(0);
            $table->foreign(['offer_id', 'customer_id'])->references(['id', 'customer_id'])->on('quotation_offers')->cascadeOnUpdate()->cascadeOnDelete();
            $table->index('customer_id');
        });
        DB::statement('ALTER TABLE quotation_offer_lines ADD CONSTRAINT quotation_offer_lines_values_check CHECK (quantity >= 1 AND customer_unit_price >= 0 AND gst_rate BETWEEN 0 AND 100 AND (NOT price_overridden OR override_reason IS NOT NULL))');

        Schema::create('quotation_offer_charges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('offer_id')->constrained('quotation_offers')->cascadeOnDelete();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->string('kind', 16);
            $table->string('description', 200)->nullable();
            $table->decimal('vendor_cost', 14, 2)->nullable();               // (I)
            $table->decimal('customer_amount', 14, 2);
            $table->decimal('gst_rate', 5, 2)->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->foreign(['offer_id', 'customer_id'])->references(['id', 'customer_id'])->on('quotation_offers')->cascadeOnUpdate()->cascadeOnDelete();
            $table->index('customer_id');
        });
        DB::statement("ALTER TABLE quotation_offer_charges ADD CONSTRAINT quotation_offer_charges_kind_check CHECK (kind IN ('shipping', 'packaging', 'setup', 'sample', 'other') AND customer_amount >= 0)");

        Schema::create('quotation_follow_ups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quotation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('due_at');
            $table->string('channel', 16)->default('call');
            $table->text('note')->nullable();
            $table->timestamp('notified_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('outcome')->nullable();
            $table->timestamps();
            $table->index(['owner_id', 'completed_at', 'due_at']);
            $table->index('quotation_id');
        });

        Schema::create('quotation_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quotation_id')->constrained()->cascadeOnDelete();
            $table->string('channel', 16);
            $table->unsignedBigInteger('vendor_request_id')->nullable();
            $table->unsignedBigInteger('vendor_id')->nullable();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->foreignId('sender_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('sender_role', 16);
            $table->text('body');
            $table->foreignId('relayed_from_id')->nullable()->constrained('quotation_messages')->nullOnDelete();
            $table->string('moderation_status', 16)->default('pending');
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->foreign(['vendor_request_id', 'vendor_id'])->references(['id', 'vendor_id'])->on('quotation_vendor_requests')->cascadeOnDelete();
            // ON UPDATE CASCADE keeps customer_id in step with the quotation on PostgreSQL. MySQL refuses to have
            // that referential action on a column that a CHECK constraint reads (error 3823), and the channel CHECK
            // below reads customer_id, so MySQL keeps the delete cascade only. A verified quotation's customer_id
            // is never reassigned in this application, so nothing depends on the update cascade there.
            Dialect::isPgsql()
                ? $table->foreign(['quotation_id', 'customer_id'])->references(['id', 'customer_id'])->on('quotations')->cascadeOnUpdate()->cascadeOnDelete()
                : $table->foreign(['quotation_id', 'customer_id'])->references(['id', 'customer_id'])->on('quotations')->cascadeOnDelete();
            $table->index(['quotation_id', 'channel', 'created_at']);
            $table->index('vendor_id');
            $table->index('customer_id');
        });
        DB::statement(<<<'SQL'
            ALTER TABLE quotation_messages ADD CONSTRAINT quotation_messages_channel_check CHECK (
                (channel = 'vendor' AND vendor_request_id IS NOT NULL AND vendor_id IS NOT NULL AND customer_id IS NULL)
                OR (channel = 'customer' AND vendor_request_id IS NULL AND vendor_id IS NULL)
            )
            SQL);
        DB::statement("ALTER TABLE quotation_messages ADD CONSTRAINT quotation_messages_values_check CHECK (sender_role IN ('staff', 'vendor', 'customer', 'system') AND moderation_status IN ('pending', 'clean', 'flagged', 'cleared', 'rejected'))");

        Schema::create('quotation_status_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quotation_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->string('from_status', 24)->nullable();
            $table->string('to_status', 24);
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('reason')->nullable();
            $table->boolean('customer_visible')->default(true);
            SchemaJson::column($table, 'metadata', null);
            $table->timestamp('created_at')->useCurrent();
            $table->foreign(['quotation_id', 'customer_id'])->references(['id', 'customer_id'])->on('quotations')->cascadeOnUpdate()->cascadeOnDelete();
            $table->index(['quotation_id', 'created_at']);
            $table->index('customer_id');
        });

        // v2.1 #5: only the SHA-256 of a 256-bit token is stored.
        Schema::create('quotation_tracking_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quotation_id')->constrained()->cascadeOnDelete();
            $table->char('token_hash', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->string('revoked_reason', 64)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['quotation_id', 'revoked_at']);
        });
        // MySQL needs the JSON default as an expression, applied after the table exists.
        SchemaJson::applyMysqlDefaults('quotation_response_lines', 'price_tiers', '[]');

    }

    public function down(): void
    {
        foreach (['quotation_tracking_tokens', 'quotation_status_history', 'quotation_messages', 'quotation_follow_ups', 'quotation_offer_charges', 'quotation_offer_lines'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('quotations', fn (Blueprint $table) => $table->dropForeign(['accepted_offer_id']));
        foreach (['quotation_offers', 'quotation_response_lines', 'quotation_responses', 'quotation_vendor_request_media', 'quotation_vendor_request_items', 'quotation_vendor_requests', 'quotation_items', 'quotations'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};

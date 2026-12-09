<?php

use App\Support\Database\Dialect;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('media', function (Blueprint $table) {
            $table->unique(['id', 'vendor_id'], 'media_vendor_identity');
        });

        Schema::table('product_revision_media', function (Blueprint $table) {
            $table->dropForeign(['media_id']);
            $table->foreign(['media_id', 'vendor_id'], 'revision_media_vendor_foreign')
                ->references(['id', 'vendor_id'])->on('media')->cascadeOnDelete();
        });

        Schema::table('quotation_vendor_requests', function (Blueprint $table) {
            $table->unique(['id', 'vendor_id', 'quotation_id'], 'quotation_vendor_request_identity');
        });

        Schema::table('quotation_messages', function (Blueprint $table) {
            $table->dropForeign(['vendor_request_id', 'vendor_id']);
            $table->foreign(['vendor_request_id', 'vendor_id', 'quotation_id'], 'quotation_message_vendor_request_foreign')
                ->references(['id', 'vendor_id', 'quotation_id'])->on('quotation_vendor_requests')->cascadeOnDelete();
        });

        Schema::table('email_otps', function (Blueprint $table) {
            $table->index(['email', 'purpose', 'last_sent_at']);
        });

        $this->setMessageInsertPolicies(requirePendingMetadata: true);
    }

    public function down(): void
    {
        $this->setMessageInsertPolicies(requirePendingMetadata: false);

        Schema::table('email_otps', function (Blueprint $table) {
            $table->dropIndex(['email', 'purpose', 'last_sent_at']);
        });

        Schema::table('quotation_messages', function (Blueprint $table) {
            $table->dropForeign('quotation_message_vendor_request_foreign');
            $table->foreign(['vendor_request_id', 'vendor_id'])
                ->references(['id', 'vendor_id'])->on('quotation_vendor_requests')->cascadeOnDelete();
        });

        Schema::table('quotation_vendor_requests', function (Blueprint $table) {
            $table->dropUnique('quotation_vendor_request_identity');
        });

        Schema::table('product_revision_media', function (Blueprint $table) {
            $table->dropForeign('revision_media_vendor_foreign');
            $table->foreign('media_id')->references('id')->on('media')->cascadeOnDelete();
        });

        Schema::table('media', function (Blueprint $table) {
            $table->dropUnique('media_vendor_identity');
        });
    }

    private function setMessageInsertPolicies(bool $requirePendingMetadata): void
    {
        // The composite foreign keys above port to MySQL, but ALTER POLICY does not: policies only exist on
        // PostgreSQL. On MySQL the same rule (a vendor message must target its own request, and cannot arrive
        // pre-sent) is enforced by App\Models\Concerns\BelongsToVendor plus GuardsPrivilegedColumns.
        if (! Dialect::isPgsql()) {
            return;
        }

        $pending = $requirePendingMetadata ? 'AND sent_at IS NULL AND read_at IS NULL AND relayed_from_id IS NULL' : '';

        DB::unprepared(<<<SQL
            ALTER POLICY quotation_messages_vendor_insert ON quotation_messages WITH CHECK (
                public.app_actor() = 'vendor' AND channel = 'vendor' AND vendor_id = public.app_vendor_id()
                AND sender_id = public.app_user_id() AND sender_role = 'vendor' {$pending}
            );
            ALTER POLICY quotation_messages_customer_insert ON quotation_messages WITH CHECK (
                public.app_actor() = 'customer' AND channel = 'customer' AND customer_id = public.app_user_id()
                AND sender_id = public.app_user_id() AND sender_role = 'customer' {$pending}
            );
            SQL);
    }
};

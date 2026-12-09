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
        Schema::table('quotation_offers', function (Blueprint $table): void {
            $table->timestamp('expiry_reminded_at')->nullable();
        });

        if (! Dialect::isPgsql()) {
            return;
        }

        DB::unprepared(<<<'SQL'
            ALTER POLICY quotations_privileged ON quotations
                USING (public.app_is_privileged() AND (public.app_actor() = 'system' OR status <> 'pending_verification'))
                WITH CHECK (public.app_is_privileged() AND (public.app_actor() = 'system' OR status <> 'pending_verification'));

            ALTER POLICY quotation_items_privileged ON quotation_items
                USING (public.app_is_privileged() AND EXISTS (SELECT 1 FROM quotations q WHERE q.id = quotation_items.quotation_id))
                WITH CHECK (public.app_is_privileged() AND EXISTS (SELECT 1 FROM quotations q WHERE q.id = quotation_items.quotation_id));

            ALTER POLICY quotation_items_customer_select ON quotation_items
                USING (public.app_actor() = 'customer' AND customer_id = public.app_user_id()
                    AND EXISTS (SELECT 1 FROM quotations q WHERE q.id = quotation_items.quotation_id));

            ALTER POLICY media_privileged ON media
                USING (public.app_is_privileged() AND (public.app_actor() = 'system' OR model_type <> 'quotation'
                    OR EXISTS (SELECT 1 FROM quotations q WHERE q.id = media.model_id)))
                WITH CHECK (public.app_is_privileged() AND (public.app_actor() = 'system' OR model_type <> 'quotation'
                    OR EXISTS (SELECT 1 FROM quotations q WHERE q.id = media.model_id)));

            ALTER POLICY media_customer_select ON media
                USING (public.app_actor() = 'customer' AND customer_id = public.app_user_id()
                    AND (model_type <> 'quotation' OR EXISTS (SELECT 1 FROM quotations q WHERE q.id = media.model_id)));
            SQL);
    }

    public function down(): void
    {
        if (Dialect::isPgsql()) {
            DB::unprepared(<<<'SQL'
            ALTER POLICY quotations_privileged ON quotations
                USING (public.app_is_privileged()) WITH CHECK (public.app_is_privileged());
            ALTER POLICY quotation_items_privileged ON quotation_items
                USING (public.app_is_privileged()) WITH CHECK (public.app_is_privileged());
            ALTER POLICY quotation_items_customer_select ON quotation_items
                USING (public.app_actor() = 'customer' AND customer_id = public.app_user_id());
            ALTER POLICY media_privileged ON media
                USING (public.app_is_privileged()) WITH CHECK (public.app_is_privileged());
            ALTER POLICY media_customer_select ON media
                USING (public.app_actor() = 'customer' AND customer_id = public.app_user_id());
            SQL);
        }

        Schema::table('quotation_offers', function (Blueprint $table): void {
            $table->dropColumn('expiry_reminded_at');
        });
    }
};

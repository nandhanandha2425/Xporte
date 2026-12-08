<?php

use App\Support\Database\Dialect;
use App\Support\Database\RowLevelSecurity as Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Row-level security, column guards, the vendor briefs view and the catalog role's grants
 * (docs/plan.md §5 level 1, v2.1 #1, #7).
 *
 * Every table except Laravel's infrastructure tables (migrations, sessions, cache, jobs, password reset tokens) has
 * FORCE ROW LEVEL SECURITY. tests/Feature/Security/RowLevelSecurityTest.php (AC-08) checks this registry against the
 * live database, so a new table fails the build until it is classified here or in a later migration.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Dialect::isPgsql()) {
            return;
        }

        // Reference data: the application may always read it; only staff or the system may write. The catalog role
        // reads the public rows only.
        foreach (['settings', 'permissions', 'roles', 'model_has_permissions', 'model_has_roles', 'role_has_permissions'] as $table) {
            Rls::readableReference($table);
        }
        $live = '(starts_at IS NULL OR starts_at <= now()) AND (ends_at IS NULL OR ends_at > now())';
        Rls::readableReference('categories', 'is_active');
        Rls::readableReference('banners', "is_active AND {$live}");
        Rls::readableReference('cms_pages', 'is_published');
        Rls::readableReference('faqs', 'is_published');
        Rls::readableReference('announcements', "is_active AND audience IN ('storefront', 'all') AND {$live}");
        // The public catalog copy holds only public data by construction (§4).
        foreach (['catalog_vendors', 'catalog_products', 'catalog_product_offerings'] as $table) {
            Rls::readableReference($table, 'true');
        }

        // Accounts: staff and the system see everyone; a user sees themself; a vendor's users see their team.
        Rls::force('users');
        Rls::policy('users', 'privileged', 'ALL', Rls::PRIVILEGED);
        Rls::policy('users', 'self_select', 'SELECT', Rls::ANY_CONTEXT.' AND id = public.app_user_id()');
        Rls::policy('users', 'vendor_team_select', 'SELECT', Rls::VENDOR.' AND vendor_id = public.app_vendor_id()');
        Rls::policy('users', 'self_update', 'UPDATE', Rls::ANY_CONTEXT.' AND id = public.app_user_id()');
        Rls::guardColumns('users', [], ['account_type', 'vendor_id', 'status', 'is_guest', 'email_verified_at', 'suspended_at', 'suspension_reason']);

        Rls::customerOwned('customer_profiles', 'user_id', ['select', 'insert', 'update']);
        Rls::customerOwned('wishlists', 'customer_id', ['select', 'insert', 'delete']);

        // Vendor-owned data (v2.1 #7).
        Rls::vendorOwned('vendors', 'id', ['select', 'update']);
        Rls::guardColumns('vendors', [], ['slug', 'status', 'source', 'rejection_reason', 'submitted_at', 'approved_at', 'verified_at', 'suspended_at', 'suspension_reason', 'invited_at', 'reviewed_by']);
        foreach ([
            'category_vendor', 'products', 'product_revisions', 'product_revision_media', 'product_specifications',
            'product_variants', 'product_offerings', 'product_offering_price_tiers', 'product_customizations',
            'product_inventory', 'product_offering_controls',
        ] as $table) {
            Rls::vendorOwned($table);
        }
        // Publishing, featuring and approval are staff decisions; vendors create products and revisions as drafts.
        Rls::guardColumns(
            'products',
            ['status=draft', 'live_revision_id', 'is_featured=false', 'featured_at', 'first_published_at', 'published_at', 'deactivated_at'],
            ['status', 'live_revision_id', 'is_featured', 'featured_at', 'first_published_at', 'published_at', 'deactivated_at', 'deactivation_reason', 'views_count'],
        );
        Rls::guardColumns(
            'product_revisions',
            ['state=draft', 'moderation_status=pending', 'reviewed_by', 'reviewed_at', 'review_notes', 'approved_at', 'published_at', 'superseded_at'],
            ['product_id', 'number', 'state', 'moderation_status', 'content_hash', 'submitted_by', 'submitted_at', 'reviewed_by', 'reviewed_at', 'review_notes', 'approved_at', 'published_at', 'superseded_at', 'withdrawn_at'],
        );

        // Quotations, vendor side: vendors read their own requests and write only their own responses.
        foreach (['quotation_vendor_requests', 'quotation_vendor_request_items', 'quotation_vendor_request_media'] as $table) {
            Rls::vendorOwned($table, 'vendor_id', ['select']);
        }
        Rls::vendorOwned('quotation_responses', 'vendor_id', ['select', 'insert', 'update']);
        Rls::guardColumns('quotation_responses', ['entered_by_admin=false'], ['entered_by_admin', 'is_late', 'is_current', 'version', 'submitted_at']);
        Rls::vendorOwned('quotation_response_lines');

        // Quotations, customer side: read-only for customers; changes go through the workflow services.
        Rls::customerOwned('quotations', 'customer_id', ['select'], "status <> 'pending_verification'");
        Rls::customerOwned('quotation_items');
        Rls::customerOwned('quotation_offers', 'customer_id', ['select'], "status <> 'draft'");
        Rls::customerOwned('quotation_offer_lines', 'customer_id', ['select'], 'EXISTS (SELECT 1 FROM quotation_offers o WHERE o.id = quotation_offer_lines.offer_id)');
        Rls::customerOwned('quotation_offer_charges', 'customer_id', ['select'], 'EXISTS (SELECT 1 FROM quotation_offers o WHERE o.id = quotation_offer_charges.offer_id)');
        Rls::customerOwned('quotation_status_history', 'customer_id', ['select'], 'customer_visible');

        // The two admin-mediated message channels (§5): each party sees only its own channel.
        Rls::force('quotation_messages');
        Rls::policy('quotation_messages', 'privileged', 'ALL', Rls::PRIVILEGED);
        Rls::policy('quotation_messages', 'vendor_select', 'SELECT', Rls::VENDOR." AND channel = 'vendor' AND vendor_id = public.app_vendor_id() AND (sent_at IS NOT NULL OR sender_id = public.app_user_id())");
        Rls::policy('quotation_messages', 'vendor_insert', 'INSERT', Rls::VENDOR." AND channel = 'vendor' AND vendor_id = public.app_vendor_id() AND sender_id = public.app_user_id() AND sender_role = 'vendor'");
        Rls::policy('quotation_messages', 'customer_select', 'SELECT', Rls::CUSTOMER." AND channel = 'customer' AND customer_id = public.app_user_id() AND (sent_at IS NOT NULL OR sender_id = public.app_user_id())");
        Rls::policy('quotation_messages', 'customer_insert', 'INSERT', Rls::CUSTOMER." AND channel = 'customer' AND customer_id = public.app_user_id() AND sender_id = public.app_user_id() AND sender_role = 'customer'");
        Rls::guardColumns('quotation_messages', ['moderation_status=pending'], []);

        // Files: vendor files, customer uploads, and staff-only files (offer PDFs, admin uploads).
        Rls::vendorOwned('media', 'vendor_id', ['select', 'insert', 'update', 'delete'], 'customer_id IS NULL');
        Rls::policy('media', 'customer_select', 'SELECT', Rls::CUSTOMER.' AND customer_id = public.app_user_id()');
        Rls::policy('media', 'customer_insert', 'INSERT', Rls::CUSTOMER.' AND customer_id = public.app_user_id() AND vendor_id IS NULL');
        Rls::guardColumns('media', ['moderation_status=pending'], ['moderation_status', 'vendor_id', 'customer_id']);

        // Notifications: every context may notify someone; each user reads only their own.
        $own = Rls::ANY_CONTEXT." AND notifiable_type = 'user' AND notifiable_id = public.app_user_id()";
        Rls::force('notifications');
        Rls::policy('notifications', 'system', 'ALL', Rls::SYSTEM);
        Rls::policy('notifications', 'insert', 'INSERT', Rls::ANY_CONTEXT);
        Rls::policy('notifications', 'own_select', 'SELECT', $own);
        Rls::policy('notifications', 'own_update', 'UPDATE', $own);
        Rls::policy('notifications', 'own_delete', 'DELETE', $own);

        // Audit log: append-only. Entries are written in the system context by App\Models\Activity; staff may read.
        Rls::force('activity_log');
        Rls::policy('activity_log', 'read', 'SELECT', Rls::PRIVILEGED);
        Rls::policy('activity_log', 'system_insert', 'INSERT', Rls::SYSTEM);
        Rls::policy('activity_log', 'system_delete', 'DELETE', Rls::SYSTEM);

        // Internal data: staff and the system only.
        foreach ([
            'email_otps', 'markup_rules', 'quotation_follow_ups', 'quotation_tracking_tokens', 'moderation_scans',
            'moderation_reviews', 'youtube_videos', 'spam_blocklist', 'internal_notes', 'contact_enquiries',
            'idempotency_keys', 'imports', 'exports', 'failed_import_rows',
            // Identifier counters (App\Support\Database\SequenceGenerator). Only the system allocates numbers.
            'sequences',
        ] as $table) {
            Rls::staffOnly($table);
        }

        // All a vendor can read about a quotation (§4): vendor-safe snapshot columns only, never customer identity.
        // security_invoker makes the row-level security of quotation_vendor_requests apply to whoever reads the view.
        DB::unprepared(<<<'SQL'
            CREATE VIEW vendor_quotation_briefs WITH (security_invoker = true, security_barrier = true) AS
            SELECT
                r.id,
                r.vendor_id,
                r.quotation_code,
                r.status,
                r.brief,
                r.delivery_city,
                r.delivery_state_code,
                r.delivery_country_code,
                r.expected_by,
                CASE WHEN r.share_budget THEN r.shared_budget END AS shared_budget,
                r.currency,
                r.respond_by,
                r.assigned_at,
                r.reminded_at,
                r.extended_count,
                r.responded_at,
                r.responded_late,
                r.declined_at,
                r.withdrawn_at,
                (SELECT count(*) FROM quotation_vendor_request_items i WHERE i.request_id = r.id) AS items_count,
                r.created_at,
                r.updated_at
            FROM quotation_vendor_requests r;
            SQL);
    }

    public function down(): void
    {
        if (! Dialect::isPgsql()) {
            return;
        }

        DB::statement('DROP VIEW IF EXISTS vendor_quotation_briefs');
        foreach (DB::select("SELECT tablename, policyname FROM pg_policies WHERE schemaname = 'public'") as $policy) {
            DB::statement(sprintf('DROP POLICY "%s" ON "%s"', $policy->policyname, $policy->tablename));
        }
        $triggers = DB::select("SELECT DISTINCT event_object_table AS table_name, trigger_name FROM information_schema.triggers WHERE trigger_schema = 'public' AND trigger_name LIKE '%\\_guard\\_%'");
        foreach ($triggers as $trigger) {
            DB::statement(sprintf('DROP TRIGGER "%s" ON "%s"', $trigger->trigger_name, $trigger->table_name));
        }
        $tables = DB::select("SELECT c.relname FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace WHERE n.nspname = 'public' AND c.relkind = 'r' AND c.relrowsecurity");
        foreach ($tables as $table) {
            DB::statement(sprintf('ALTER TABLE "%1$s" NO FORCE ROW LEVEL SECURITY, DISABLE ROW LEVEL SECURITY', $table->relname));
        }
        DB::statement('REVOKE ALL ON ALL TABLES IN SCHEMA public FROM '.Rls::catalogRole());
    }
};

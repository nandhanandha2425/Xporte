<?php

use App\Support\Database\Dialect;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The vendor-safe quotation brief view, for MySQL.
 *
 * PostgreSQL builds this view inside 2026_12_04_121400_enable_row_level_security with
 * `WITH (security_invoker = true, security_barrier = true)`, which makes the caller's row-level security apply to
 * the rows the view returns. MySQL has neither option and no row-level security at all, so the view body is the same
 * but its isolation comes from App\Models\VendorQuotationBrief, which carries the BelongsToVendor scope.
 *
 * The column list and the `shared_budget` masking are the ones the vendor panel relies on, so both engines return
 * identical shapes and the same hidden-customer-data guarantees.
 */
return new class extends Migration
{
    public function up(): void
    {
        // PostgreSQL already created this view in the row-level security migration.
        if (Dialect::isPgsql()) {
            return;
        }

        // `migrate:fresh` drops tables but not views, so a re-run finds the previous view still in place.
        DB::unprepared('DROP VIEW IF EXISTS vendor_quotation_briefs');

        DB::unprepared(<<<'SQL'
            CREATE VIEW vendor_quotation_briefs AS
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
            FROM quotation_vendor_requests r
            SQL);
    }

    public function down(): void
    {
        if (Dialect::isPgsql()) {
            return;
        }

        DB::unprepared('DROP VIEW IF EXISTS vendor_quotation_briefs');
    }
};

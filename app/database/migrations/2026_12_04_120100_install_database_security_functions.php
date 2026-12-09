<?php

use App\Support\Database\Dialect;
use App\Support\Database\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Functions used by the row-level security policies and column guards (docs/plan.md v2.1 #7), and pg_trgm for
 * catalog search. pg_trgm is a trusted extension, so the database owner (mp_app) may create it.
 *
 * PostgreSQL only. On MySQL (Hostinger shared hosting) there is no pg_trgm, no custom GUCs and no way to install a
 * trigger function, so this migration records as applied and does nothing; tenant isolation there comes from
 * App\Models\Concerns\BelongsToVendor and BelongsToCustomer, and search from a FULLTEXT index.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Dialect::isPgsql()) {
            return;
        }

        DB::statement('CREATE EXTENSION IF NOT EXISTS pg_trgm');
        RowLevelSecurity::installFunctions();
    }

    public function down(): void
    {
        if (! Dialect::isPgsql()) {
            return;
        }

        DB::unprepared(<<<'SQL'
            DROP FUNCTION IF EXISTS public.guard_privileged_columns();
            DROP FUNCTION IF EXISTS public.app_is_privileged();
            DROP FUNCTION IF EXISTS public.app_user_id();
            DROP FUNCTION IF EXISTS public.app_vendor_id();
            DROP FUNCTION IF EXISTS public.app_actor();
            SQL);
    }
};

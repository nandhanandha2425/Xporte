<?php

namespace App\Support\Database;

use Illuminate\Support\Facades\DB;

/**
 * Gap-free number allocation for human-readable identifiers (quotation codes).
 *
 * PostgreSQL uses the `quotation_code_seq` sequence created by
 * 2026_12_04_120800_create_quotation_tables. MySQL has no standalone sequences, so the same numbers come from a
 * small `sequences` table whose row is locked for the duration of the caller's transaction. Both paths must be
 * called inside a transaction: PostgreSQL's `nextval` is atomic on its own, but the MySQL row lock is what keeps
 * two concurrent verifications from receiving the same number.
 */
final class SequenceGenerator
{
    /**
     * Next value for $name. The caller must already hold a database transaction on MySQL.
     */
    public function next(string $name): int
    {
        if (Dialect::isPgsql()) {
            return (int) DB::scalar('select nextval(?)', [$name]);
        }

        // Lock the counter row first so the read-modify-write cannot interleave with another request.
        DB::table('sequences')->insertOrIgnore(['name' => $name, 'value' => 1000]);
        $current = DB::table('sequences')->where('name', $name)->lockForUpdate()->value('value');
        $next = (int) $current + 1;
        DB::table('sequences')->where('name', $name)->update(['value' => $next]);

        return $next;
    }
}

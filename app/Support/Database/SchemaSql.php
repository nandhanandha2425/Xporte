<?php

namespace App\Support\Database;

use Illuminate\Support\Facades\DB;

/**
 * Write-once schema helpers for statements that differ between PostgreSQL and MySQL.
 *
 * The migrations carry a lot of raw SQL: CHECK constraints with POSIX regexes, expression and partial indexes, JSON
 * operators, catalog introspection. Rather than fork every migration, the handful of constructs that genuinely
 * differ go through here, so each migration reads the same on both drivers and the difference is stated once.
 */
final class SchemaSql
{
    /**
     * Execute a statement only where the database is PostgreSQL.
     *
     * Used by the migrations that install row-level security, tenant triggers and pg_trgm. On MySQL those objects
     * do not exist; the application-layer scopes in App\Models\Concerns take over, and the migration records as
     * applied so the history stays linear.
     */
    public static function pgsqlOnly(string $sql): void
    {
        if (Dialect::isPgsql()) {
            DB::statement($sql);
        }
    }

    /** A regular-expression CHECK: `~` on PostgreSQL, `REGEXP` on MySQL. */
    public static function regexCheck(string $table, string $name, string $column, string $pattern): void
    {
        $operator = Dialect::isPgsql() ? '~' : 'REGEXP';

        self::statement(sprintf(
            'ALTER TABLE %s ADD CONSTRAINT %s CHECK (%s %s %s)',
            $table,
            $name,
            $column,
            $operator,
            self::literal($pattern),
        ));
    }

    /**
     * A unique index whose key is an expression.
     *
     * MySQL cannot index `lower(email)` directly. The portable rendering is a generated column that stores the
     * lowered value plus a unique index over it; PostgreSQL keeps the expression index it already had.
     */
    public static function uniqueLowerIndex(string $table, string $name, string $column): void
    {
        if (Dialect::isPgsql()) {
            self::statement(sprintf('CREATE UNIQUE INDEX %s ON %s (lower(%s))', $name, $table, $column));

            return;
        }

        $generated = $column.'_lower';

        if (! self::columnExists($table, $generated)) {
            DB::statement(sprintf(
                'ALTER TABLE %s ADD COLUMN %s VARCHAR(255) GENERATED ALWAYS AS (LOWER(%s)) STORED',
                $table,
                $generated,
                $column,
            ));
        }

        self::statement(sprintf('CREATE UNIQUE INDEX %s ON %s (%s)', $name, $table, $generated));
    }

    /** A non-unique index over an expression, same two renderings. */
    public static function lowerIndex(string $table, string $name, string $column): void
    {
        if (Dialect::isPgsql()) {
            self::statement(sprintf('CREATE INDEX %s ON %s (lower(%s))', $name, $table, $column));

            return;
        }

        $generated = $column.'_lower';

        if (! self::columnExists($table, $generated)) {
            DB::statement(sprintf(
                'ALTER TABLE %s ADD COLUMN %s VARCHAR(255) GENERATED ALWAYS AS (LOWER(%s)) STORED',
                $table,
                $generated,
                $column,
            ));
        }

        self::statement(sprintf('CREATE INDEX %s ON %s (%s)', $name, $table, $generated));
    }

    /**
     * A unique index that only covers some rows.
     *
     * PostgreSQL supports `WHERE` on the index. MySQL does not, so the predicate becomes a nullable marker column
     * that is set only for the covered rows; NULLs do not collide in a unique index, which reproduces the partial
     * uniqueness exactly.
     *
     * @param  string  $predicate  the PostgreSQL WHERE clause
     * @param  string  $marker  generated column expression that yields a value only under $predicate
     */
    public static function partialUniqueIndex(string $table, string $name, string $columns, string $predicate, string $marker): void
    {
        if (Dialect::isPgsql()) {
            self::statement(sprintf('CREATE UNIQUE INDEX %s ON %s (%s) WHERE %s', $name, $table, $columns, $predicate));

            return;
        }

        $markerColumn = $name.'_marker';

        if (! self::columnExists($table, $markerColumn)) {
            DB::statement(sprintf(
                'ALTER TABLE %s ADD COLUMN %s VARCHAR(64) GENERATED ALWAYS AS (CASE WHEN %s THEN \'active\' ELSE NULL END) STORED',
                $table,
                $markerColumn,
                self::mysqlPredicate($predicate),
            ));
        }

        self::statement(sprintf('CREATE UNIQUE INDEX %s ON %s (%s, %s)', $name, $table, $columns, $markerColumn));
    }

    /** True when $table.$column exists (used to make the helpers idempotent inside a single migration). */
    public static function columnExists(string $table, string $column): bool
    {
        return DB::getSchemaBuilder()->hasColumn($table, $column);
    }

    private static function statement(string $sql): void
    {
        DB::statement($sql);
    }

    private static function literal(string $value): string
    {
        return "'".str_replace("'", "''", $value)."'";
    }

    /** Translate the few PostgreSQL spellings that appear in index predicates into MySQL equivalents. */
    private static function mysqlPredicate(string $predicate): string
    {
        return str_replace(
            [' IS DISTINCT FROM ', ' IS NOT DISTINCT FROM ', 'lower('],
            [' <=> ', ' <=> ', 'LOWER('],
            $predicate,
        );
    }
}

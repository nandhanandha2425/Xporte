<?php

namespace App\Support\Database;

/**
 * SQL fragments for catalog search that differ between PostgreSQL and MySQL.
 *
 * PostgreSQL has a generated `search_vector` tsvector with a GIN index, `websearch_to_tsquery` for user input,
 * `ts_rank_cd` for ordering, `ILIKE` for case-insensitive matching and `NULLS LAST` for sorting.
 *
 * MySQL has a FULLTEXT index over (name, short_description) queried with `MATCH … AGAINST`, no relevance function
 * usable in ORDER BY alongside other sorts, and `LIKE` on the default utf8mb4_unicode_ci collation is already
 * case-insensitive. NULL ordering is emulated with `x IS NULL, x`.
 *
 * Keeping the differences here means App\Domain\Catalog\ProductSearch reads the same on both engines.
 */
final class SearchDialect
{
    /**
     * Case-insensitive "contains" predicate for $column against an escaped LIKE pattern.
     *
     * @phpstan-param non-empty-string $column
     *
     * @phpstan-return non-empty-string
     */
    public static function contains(string $column, string $placeholder = '?'): string
    {
        return Dialect::isPgsql()
            ? "{$column} ilike {$placeholder} escape '!'"
            : "{$column} like {$placeholder} escape '!'";
    }

    /**
     * Full-text match against the user's search terms.
     *
     * @phpstan-return non-empty-string
     */
    public static function fullText(): string
    {
        return Dialect::isPgsql()
            ? "search_vector @@ websearch_to_tsquery('simple', ?)"
            : 'MATCH (name, short_description) AGAINST (? IN BOOLEAN MODE)';
    }

    /**
     * Relevance ordering expression for the "recommended" sort.
     *
     * @phpstan-return non-empty-string
     */
    public static function relevance(): string
    {
        return Dialect::isPgsql()
            ? "ts_rank_cd(search_vector, websearch_to_tsquery('simple', ?)) desc"
            : 'MATCH (name, short_description) AGAINST (? IN BOOLEAN MODE) desc';
    }

    /**
     * Put NULLs last without the `NULLS LAST` keyword, which MySQL does not accept.
     *
     * @param  literal-string  $expression
     * @param  'asc'|'desc'  $direction
     *
     * @phpstan-return literal-string&non-empty-string
     */
    public static function orderNullsLast(string $expression, string $direction = 'asc'): string
    {
        // PostgreSQL understands NULLS LAST directly and can use an index for it.
        if (Dialect::isPgsql()) {
            return "{$expression} {$direction} nulls last";
        }

        return "{$expression} IS NULL, {$expression} {$direction}";
    }

    /** MySQL boolean-mode terms: strip the operator characters so user input cannot change the query shape. */
    public static function booleanTerms(string $search): string
    {
        $cleaned = preg_replace('/[+\-><()~*"@]+/', ' ', $search) ?? '';

        return trim($cleaned);
    }

    /**
     * Unsigned decimal cast used by the report aggregates.
     *
     * @phpstan-return non-empty-string
     */
    public static function decimal(string $expression, int $precision = 24, int $scale = 2): string
    {
        return Dialect::isPgsql()
            ? "({$expression})::numeric({$precision},{$scale})"
            : "CAST(({$expression}) AS DECIMAL({$precision},{$scale}))";
    }

    /**
     * COUNT(*) FILTER (WHERE …) has no MySQL equivalent before 8.0 and is rewritten as SUM(CASE …).
     *
     * @phpstan-return non-empty-string
     */
    public static function countWhere(string $predicate): string
    {
        return Dialect::isPgsql()
            ? "count(*) filter (where {$predicate})"
            : "SUM(CASE WHEN {$predicate} THEN 1 ELSE 0 END)";
    }

    /**
     * "This JSON field is not equal to $value", tolerating a missing key.
     *
     * PostgreSQL reads a jsonb field with `->>` and compares with `IS DISTINCT FROM`. MySQL uses
     * `JSON_UNQUOTE(JSON_EXTRACT(...))` and `<=>`; `COALESCE` makes an absent key compare as not-equal, which is what
     * the PostgreSQL form already does.
     *
     * @phpstan-return non-empty-string
     */
    public static function jsonNotEquals(string $column, string $key, string $value): string
    {
        $literal = "'".str_replace("'", "''", $value)."'";

        return Dialect::isPgsql()
            ? "({$column}->>'{$key}') IS DISTINCT FROM {$literal}"
            : "COALESCE(JSON_UNQUOTE(JSON_EXTRACT({$column}, '$.{$key}')), '') <> {$literal}";
    }
}

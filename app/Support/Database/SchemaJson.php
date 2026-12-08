<?php

namespace App\Support\Database;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/**
 * Portable JSON column definitions.
 *
 * PostgreSQL stores these as `jsonb` (indexable, operators available) with a plain `'[]'` default. MySQL's JSON type
 * accepts neither the `jsonb` spelling nor a string literal default, so the column is created as `json` with no
 * default there and the value is supplied by the model instead (see App\Models\Concerns\HasJsonDefaults).
 *
 * Keeping this in one place means the twenty JSON columns in the schema are declared identically in every migration.
 */
final class SchemaJson
{
    /**
     * @param  string|null  $default  the PostgreSQL default literal, e.g. '[]' or '{}'; null means nullable
     */
    public static function column(Blueprint $table, string $name, ?string $default = null): void
    {
        if (Dialect::isPgsql()) {
            $column = $table->jsonb($name);

            if ($default !== null) {
                $column->default($default);
            } else {
                $column->nullable();
            }

            return;
        }

        // MySQL 8.0.13+ accepts a JSON default only as a parenthesised expression, which Blueprint cannot emit.
        // Add the column NOT NULL and then set the default with raw DDL, so a plain INSERT that omits the column
        // behaves exactly as it does on PostgreSQL. Models also carry the same default (HasJsonDefaults) for the
        // Eloquent path, which keeps casts returning arrays rather than null.
        $table->json($name)->nullable($default === null);
    }

    /** Second half of the MySQL default, run after the table exists. */
    public static function applyMysqlDefaults(string $table, string $column, string $default): void
    {
        if (Dialect::isPgsql()) {
            return;
        }

        $expression = $default === '{}' ? '(JSON_OBJECT())' : '(JSON_ARRAY())';

        // MODIFY rather than ALTER COLUMN … SET DEFAULT: MySQL only accepts the latter when the column is the only
        // one in the table, and here it never is. The column is back-quoted because `values` is a reserved word.
        DB::statement("ALTER TABLE {$table} MODIFY `{$column}` JSON NOT NULL DEFAULT {$expression}");
    }
}

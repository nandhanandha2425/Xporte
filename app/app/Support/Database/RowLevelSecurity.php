<?php

namespace App\Support\Database;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Builds the PostgreSQL row-level security policies described in docs/plan.md v2.1 #7.
 *
 * Every policy names a role: the application role (mp_app) or the read-only catalog role (mp_catalog). No other
 * role gets a policy, and every protected table uses FORCE ROW LEVEL SECURITY, so any other login sees nothing.
 * The policies read the app.actor, app.vendor_id and app.user_id settings, which App\Support\Database\DatabaseContext
 * writes for each request and job. With no context set, app_actor() is NULL and every policy is false.
 *
 * Migrations call these helpers with literal table names, so re-running an old migration always produces the same SQL.
 */
final class RowLevelSecurity
{
    public const string PRIVILEGED = 'public.app_is_privileged()';

    public const string SYSTEM = "public.app_actor() = 'system'";

    public const string VENDOR = "public.app_actor() = 'vendor'";

    public const string CUSTOMER = "public.app_actor() = 'customer'";

    public const string ANY_CONTEXT = 'public.app_actor() IS NOT NULL';

    public static function appRole(): string
    {
        return self::ident((string) config('database.connections.pgsql.username'));
    }

    public static function catalogRole(): string
    {
        return self::ident((string) config('database.connections.catalog.username'));
    }

    /** The helper functions the policies call, plus the trigger that guards staff-only columns. */
    public static function installFunctions(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION public.app_actor() RETURNS text
                LANGUAGE sql STABLE PARALLEL SAFE
                AS $$ SELECT nullif(pg_catalog.current_setting('app.actor', true), '') $$;

            CREATE OR REPLACE FUNCTION public.app_vendor_id() RETURNS bigint
                LANGUAGE sql STABLE PARALLEL SAFE
                AS $$ SELECT nullif(pg_catalog.current_setting('app.vendor_id', true), '')::bigint $$;

            CREATE OR REPLACE FUNCTION public.app_user_id() RETURNS bigint
                LANGUAGE sql STABLE PARALLEL SAFE
                AS $$ SELECT nullif(pg_catalog.current_setting('app.user_id', true), '')::bigint $$;

            CREATE OR REPLACE FUNCTION public.app_is_privileged() RETURNS boolean
                LANGUAGE sql STABLE PARALLEL SAFE
                AS $$ SELECT coalesce(public.app_actor() IN ('system', 'staff'), false) $$;

            -- Trigger arguments name the columns only staff or the system may change. On INSERT, an argument of the
            -- form "column=value" requires that value ("column" alone requires NULL), so vendors and customers can
            -- only create rows in their initial state.
            CREATE OR REPLACE FUNCTION public.guard_privileged_columns() RETURNS trigger
                LANGUAGE plpgsql
                AS $$
            DECLARE
                spec text;
                col text;
                expected text;
                new_row jsonb := to_jsonb(NEW);
                old_row jsonb;
            BEGIN
                IF public.app_is_privileged() THEN
                    RETURN NEW;
                END IF;
                IF TG_OP = 'UPDATE' THEN
                    old_row := to_jsonb(OLD);
                END IF;
                FOREACH spec IN ARRAY TG_ARGV LOOP
                    col := split_part(spec, '=', 1);
                    IF TG_OP = 'UPDATE' THEN
                        IF (new_row -> col) IS DISTINCT FROM (old_row -> col) THEN
                            RAISE EXCEPTION 'only staff can change %.%', TG_TABLE_NAME, col
                                USING ERRCODE = 'insufficient_privilege';
                        END IF;
                    ELSE
                        expected := nullif(split_part(spec, '=', 2), '');
                        IF (new_row ->> col) IS DISTINCT FROM expected THEN
                            RAISE EXCEPTION 'only staff can set %.%', TG_TABLE_NAME, col
                                USING ERRCODE = 'insufficient_privilege';
                        END IF;
                    END IF;
                END LOOP;
                RETURN NEW;
            END
            $$;
            SQL);
    }

    /**
     * Vendor-owned data: staff and the system see every row, a vendor sees rows whose $column is its own vendor id.
     *
     * @param  list<'select'|'insert'|'update'|'delete'>  $vendorCommands  what a vendor may do with its own rows
     */
    public static function vendorOwned(string $table, string $column = 'vendor_id', array $vendorCommands = ['select', 'insert', 'update', 'delete'], ?string $vendorCheck = null): void
    {
        self::ident($table);
        $own = self::VENDOR.' AND '.self::ident($column).' = public.app_vendor_id()';
        $check = $vendorCheck === null ? $own : "{$own} AND ({$vendorCheck})";

        self::force($table);
        self::privilegedPolicy($table);
        self::commandPolicies($table, 'vendor', $vendorCommands, $own, $check);
    }

    /**
     * Customer-owned data: staff and the system see every row, a customer sees rows whose $column is its own user id.
     *
     * @param  list<'select'|'insert'|'update'|'delete'>  $customerCommands
     */
    public static function customerOwned(string $table, string $column = 'customer_id', array $customerCommands = ['select'], ?string $visibleWhen = null): void
    {
        self::ident($table);
        $own = self::CUSTOMER.' AND '.self::ident($column).' = public.app_user_id()';
        $using = $visibleWhen === null ? $own : "{$own} AND ({$visibleWhen})";

        self::force($table);
        self::privilegedPolicy($table);
        self::commandPolicies($table, 'customer', $customerCommands, $using, $own);
    }

    /** Internal data only staff and the system may touch (markup rules, notes, moderation, tokens, ...). */
    public static function staffOnly(string $table): void
    {
        self::force($table);
        self::privilegedPolicy($table);
    }

    /**
     * Reference data the application may always read but only staff or the system may write: roles, permissions,
     * settings, categories and site content. These rows hold nothing private, and they are needed before a request
     * has a context (resolving the session user, checking panel access, loading settings), so reads are not limited.
     * With $catalogCondition, the read-only catalog role may also read the rows matching it.
     */
    public static function readableReference(string $table, ?string $catalogCondition = null): void
    {
        $app = self::appRole();

        self::force($table);
        self::run(<<<SQL
            CREATE POLICY {$table}_read ON {$table} FOR SELECT TO {$app} USING (true);
            CREATE POLICY {$table}_write ON {$table} FOR ALL TO {$app}
                USING (public.app_is_privileged()) WITH CHECK (public.app_is_privileged());
            SQL);

        if ($catalogCondition !== null) {
            self::catalogRead($table, $catalogCondition);
        }
    }

    /** Lets the read-only catalog role SELECT the rows matching $condition, and nothing else. */
    public static function catalogRead(string $table, string $condition): void
    {
        $catalog = self::catalogRole();
        self::ident($table);

        self::run(<<<SQL
            GRANT SELECT ON TABLE {$table} TO {$catalog};
            CREATE POLICY {$table}_catalog_read ON {$table} FOR SELECT TO {$catalog} USING ({$condition});
            SQL);
    }

    /** A hand-written policy for tables with mixed ownership (users, messages, media, notifications). */
    public static function policy(string $table, string $name, string $command, string $using, ?string $check = null): void
    {
        $app = self::appRole();
        self::ident($table);
        self::ident($name);
        $command = strtoupper($command);
        $clauses = match ($command) {
            'SELECT', 'DELETE' => "USING ({$using})",
            'INSERT' => 'WITH CHECK ('.($check ?? $using).')',
            'UPDATE', 'ALL' => "USING ({$using}) WITH CHECK (".($check ?? $using).')',
            default => throw new InvalidArgumentException("Unknown policy command {$command}"),
        };

        self::run("CREATE POLICY {$table}_{$name} ON {$table} FOR {$command} TO {$app} {$clauses};");
    }

    /**
     * Columns only staff or the system may change (and, on INSERT, must keep their initial value).
     *
     * @param  list<string>  $insertSpecs  "column" (must be NULL) or "column=value"
     * @param  list<string>  $updateColumns
     */
    public static function guardColumns(string $table, array $insertSpecs, array $updateColumns): void
    {
        self::ident($table);
        if ($insertSpecs !== []) {
            $args = self::triggerArgs($insertSpecs);
            self::run("CREATE TRIGGER {$table}_guard_insert BEFORE INSERT ON {$table} FOR EACH ROW EXECUTE FUNCTION public.guard_privileged_columns({$args});");
        }
        if ($updateColumns !== []) {
            $args = self::triggerArgs($updateColumns);
            self::run("CREATE TRIGGER {$table}_guard_update BEFORE UPDATE ON {$table} FOR EACH ROW EXECUTE FUNCTION public.guard_privileged_columns({$args});");
        }
    }

    public static function force(string $table): void
    {
        self::ident($table);
        self::run("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY; ALTER TABLE {$table} FORCE ROW LEVEL SECURITY;");
    }

    private static function privilegedPolicy(string $table): void
    {
        self::policy($table, 'privileged', 'ALL', self::PRIVILEGED);
    }

    /** @param  list<string>  $commands */
    private static function commandPolicies(string $table, string $actor, array $commands, string $using, string $check): void
    {
        foreach ($commands as $command) {
            self::policy($table, "{$actor}_{$command}", $command, $using, $check);
        }
    }

    /** @param  list<string>  $values */
    private static function triggerArgs(array $values): string
    {
        foreach ($values as $value) {
            if (preg_match('/^[a-z_]+(=[a-z0-9_]*)?$/', $value) !== 1) {
                throw new InvalidArgumentException("Invalid guarded column spec {$value}");
            }
        }

        return implode(', ', array_map(fn (string $value) => "'{$value}'", $values));
    }

    /**
     * Runs DDL built by these helpers. Identifiers are checked by ident() and policy conditions are SQL written in
     * migrations, never user input, so the statements are not literal strings only because they are assembled.
     */
    private static function run(string $sql): void
    {
        DB::unprepared($sql); // @phpstan-ignore argument.type (assembled from validated identifiers; see above)
    }

    /** Table, column, policy and role names are plain lower-case identifiers; anything else is refused. */
    private static function ident(string $name): string
    {
        if (preg_match('/^[a-z_][a-z0-9_]*$/', $name) !== 1) {
            throw new InvalidArgumentException("Unexpected database identifier {$name}");
        }

        return $name;
    }
}

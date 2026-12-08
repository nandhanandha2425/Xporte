<?php

use App\Support\Database\Dialect;
use App\Support\Database\RowLevelSecurity;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

/*
 * PV-01: the read-only catalog role (mp_catalog) behind the customer website and public API can read the public
 * catalog copy and published site content, and nothing else (docs/plan.md §5 level 1).
 */

uses(RefreshDatabase::class);

// These assertions describe PostgreSQL-specific infrastructure: row-level security policies, the mp_catalog
// role, pg_catalog introspection and the server's own settings. MySQL has none of them, so this suite is
// skipped there; tests/Feature/Security/TenantIsolationTest.php covers the same boundaries on MySQL.
beforeEach(function (): void {
    if (! Dialect::isPgsql()) {
        $this->markTestSkipped('PostgreSQL-only: row-level security and the catalog role do not exist on MySQL.');
    }
});

const CATALOG_READABLE = ['announcements', 'banners', 'catalog_product_offerings', 'catalog_products', 'catalog_vendors', 'categories', 'cms_pages', 'faqs'];

/** Runs $statement on the catalog connection and returns the SQLSTATE it failed with, or null. */
function catalogSqlState(callable $statement): ?string
{
    try {
        DB::connection('catalog')->transaction(fn (ConnectionInterface $connection) => $statement($connection));
    } catch (QueryException $exception) {
        return (string) $exception->getCode();
    }

    return null;
}

/** @return list<string> every table, view and materialized view in the public schema */
function publicRelations(): array
{
    return collect(DB::select(
        "SELECT c.relname FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace
          WHERE n.nspname = 'public' AND c.relkind IN ('r', 'p', 'v', 'm') ORDER BY 1"
    ))->pluck('relname')->all();
}

it('grants the catalog role SELECT on the public tables and no other privilege anywhere', function () {
    $role = RowLevelSecurity::catalogRole();
    $privileges = [];
    foreach (publicRelations() as $relation) {
        foreach (['SELECT', 'INSERT', 'UPDATE', 'DELETE', 'TRUNCATE', 'REFERENCES', 'TRIGGER'] as $privilege) {
            if (DB::scalar('SELECT has_table_privilege(?, ?, ?)', [$role, "public.{$relation}", $privilege])) {
                $privileges[$relation][] = $privilege;
            }
        }
    }

    expect($privileges)->toBe(array_fill_keys(CATALOG_READABLE, ['SELECT']));
});

it('refuses the catalog role every other table and view', function () {
    $refusals = [];
    foreach (array_diff(publicRelations(), CATALOG_READABLE) as $relation) {
        $refusals[$relation] = catalogSqlState(fn (ConnectionInterface $catalog) => $catalog->select("SELECT 1 FROM {$relation} LIMIT 1"));
    }

    expect($refusals)->not->toBeEmpty()
        ->and(array_values(array_unique($refusals)))->toBe(['42501'])
        ->and(array_keys($refusals))->toContain('users', 'vendors', 'customer_profiles', 'quotations', 'product_revisions',
            'product_offerings', 'product_inventory', 'markup_rules', 'media', 'vendor_quotation_briefs', 'sessions', 'settings');
});

it('gives the catalog role no use of any sequence', function () {
    $role = RowLevelSecurity::catalogRole();
    $sequences = collect(DB::select("SELECT sequence_name FROM information_schema.sequences WHERE sequence_schema = 'public'"))->pluck('sequence_name');

    expect($sequences)->toContain('quotation_code_seq');
    foreach ($sequences as $sequence) {
        foreach (['SELECT', 'USAGE', 'UPDATE'] as $privilege) {
            expect(DB::scalar('SELECT has_sequence_privilege(?, ?, ?)', [$role, "public.{$sequence}", $privilege]))->toBeFalse("{$privilege} on {$sequence}");
        }
    }
    expect(catalogSqlState(fn (ConnectionInterface $catalog) => $catalog->select('SELECT last_value FROM quotation_code_seq')))->toBe('42501');
});

it('cannot change the tables it can read, even in a read-write transaction', function (string $table) {
    $write = fn (string $sql) => catalogSqlState(function (ConnectionInterface $catalog) use ($sql) {
        $catalog->statement('SET TRANSACTION READ WRITE');
        $catalog->statement($sql);
    });

    expect($write("DELETE FROM {$table}"))->toBe('42501')
        ->and($write("UPDATE {$table} SET updated_at = now()"))->toBe('42501')
        ->and($write("INSERT INTO {$table} DEFAULT VALUES"))->toBe('42501')
        ->and($write("TRUNCATE {$table}"))->toBe('42501')
        // Without asking for read-write, the session default refuses any write first.
        ->and(catalogSqlState(fn (ConnectionInterface $catalog) => $catalog->statement("DELETE FROM {$table}")))->toBe('25006');
})->with(CATALOG_READABLE);

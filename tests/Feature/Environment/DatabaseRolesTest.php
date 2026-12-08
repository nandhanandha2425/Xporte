<?php

use App\Support\Database\Dialect;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

it('runs PostgreSQL 18 with UTF-8 and UTC', function () {
    expect((int) DB::scalar('show server_version_num'))->toBeGreaterThanOrEqual(180000)->toBeLessThan(190000)
        ->and(DB::scalar('show server_encoding'))->toBe('UTF8')
        ->and(DB::scalar('show timezone'))->toBeIn(['UTC', 'Etc/UTC']);
});

it('connects the application as mp_app without superuser powers', function () {
    $role = DB::selectOne(
        'select rolname, rolsuper, rolbypassrls, rolcreatedb, rolcreaterole, rolreplication
           from pg_roles where rolname = current_user'
    );

    // NOBYPASSRLS matters: row-level security (Phase 1) must apply to the application role.
    expect($role->rolname)->toBe('mp_app')
        ->and($role->rolsuper)->toBeFalse()
        ->and($role->rolbypassrls)->toBeFalse()
        ->and($role->rolcreatedb)->toBeFalse()
        ->and($role->rolcreaterole)->toBeFalse()
        ->and($role->rolreplication)->toBeFalse();
});

it('connects the public catalog as the read-only mp_catalog role', function () {
    $catalog = DB::connection('catalog');

    expect($catalog->scalar('select current_user'))->toBe('mp_catalog')
        ->and($catalog->scalar('show default_transaction_read_only'))->toBe('on')
        ->and($catalog->scalar('show statement_timeout'))->toBe('10s');

    $role = $catalog->selectOne(
        'select rolsuper, rolbypassrls, rolcreatedb, rolcreaterole from pg_roles where rolname = current_user'
    );
    expect($role->rolsuper)->toBeFalse()
        ->and($role->rolbypassrls)->toBeFalse()
        ->and($role->rolcreatedb)->toBeFalse()
        ->and($role->rolcreaterole)->toBeFalse();
});

it('denies the catalog role every write, even when it asks for a read-write transaction', function (string $sql, string $error) {
    $catalog = DB::connection('catalog');

    expect(fn () => $catalog->transaction(function (ConnectionInterface $connection) use ($sql) {
        $connection->statement('set transaction read write');
        $connection->statement($sql);
    }))->toThrow(QueryException::class, $error);
})->with([
    'tables in public' => ['create table public.phase0_probe (id int)', 'permission denied for schema public'],
    'temporary tables' => ['create temporary table phase0_probe (id int)', 'permission denied to create temporary tables'],
    'schemas' => ['create schema phase0_probe', 'permission denied for database'],
]);

it('refuses writes from the catalog role by default', function () {
    expect(fn () => DB::connection('catalog')->statement('create table public.phase0_probe (id int)'))
        ->toThrow(QueryException::class, 'read-only transaction');
});

// These assertions describe PostgreSQL-specific infrastructure: row-level security policies, the mp_catalog
// role, pg_catalog introspection and the server's own settings. MySQL has none of them, so this suite is
// skipped there; tests/Feature/Security/TenantIsolationTest.php covers the same boundaries on MySQL.
beforeEach(function (): void {
    if (! Dialect::isPgsql()) {
        $this->markTestSkipped('PostgreSQL-only: row-level security and the catalog role do not exist on MySQL.');
    }
});

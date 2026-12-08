<?php

use App\Enums\DbActor;
use App\Models\User;
use App\Support\Database\DatabaseContext;
use App\Support\Database\Dialect;
use App\Support\Database\RowLevelSecurity;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

it('configures separate migrate, runtime app, and read-only catalog connections', function (): void {
    $pgsql = config('database.connections.pgsql');
    $migrate = config('database.connections.migrate');
    $catalog = config('database.connections.catalog');

    expect($pgsql)->toBeArray()
        ->and($migrate)->toBeArray()
        ->and($catalog)->toBeArray()
        ->and($migrate['driver'])->toBe('pgsql')
        ->and($catalog['driver'])->toBe('pgsql')
        ->and($catalog['username'])->toBe('mp_catalog');

    $context = app(DatabaseContext::class);

    expect($context->handles('pgsql'))->toBeTrue()
        ->and($context->handles('migrate'))->toBeTrue()
        ->and($context->handles('catalog'))->toBeFalse()
        ->and(RowLevelSecurity::appRole())->toBe('mp_app')
        ->and(RowLevelSecurity::catalogRole())->toBe('mp_catalog');
});

it('executes queries cleanly on the migrate connection and denies private writes on catalog', function (): void {
    $currentUser = DB::connection('migrate')->selectOne('SELECT current_user AS role');

    expect($currentUser->role)->not->toBeEmpty();

    $catalogRowCount = DB::connection('catalog')->table('catalog_products')->count();
    expect($catalogRowCount)->toBeInt();

    expect(fn () => DB::connection('catalog')->table('users')->count())
        ->toThrow(QueryException::class);

    expect(fn () => DB::connection('catalog')->table('catalog_products')->insert([
        'id' => 999999,
        'vendor_id' => 1,
        'slug' => 'unauthorized',
        'name' => 'Unauthorized',
        'category_id' => 1,
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(QueryException::class);

    app(DatabaseContext::class)->set(DbActor::System);
    expect(User::query()->count())->toBeInt();
});

it('defines separated mp_migrate and runtime mp_app roles in production infrastructure configs', function (): void {
    $prodInit = file_get_contents(base_path('docker/postgres/prod-initdb/10-marketplace-prod.sh'));
    $prodCompose = file_get_contents(base_path('compose.prod.yaml'));
    $prodEnv = file_get_contents(base_path('.env.prod.example'));
    $dockerfile = file_get_contents(base_path('docker/php/Dockerfile'));
    $prodIni = file_get_contents(base_path('docker/php/conf.d/prod.ini'));

    expect($prodInit)->toBeString()
        ->toContain('CREATE ROLE mp_migrate WITH LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOREPLICATION NOBYPASSRLS')
        ->toContain('CREATE ROLE mp_app WITH LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOREPLICATION NOBYPASSRLS')
        ->toContain('CREATE DATABASE marketplace OWNER mp_migrate')
        ->toContain('GRANT mp_app TO mp_migrate WITH INHERIT TRUE, SET FALSE')
        ->toContain('ALTER SCHEMA public OWNER TO mp_migrate')
        ->toContain('GRANT SELECT, INSERT, UPDATE, DELETE ON TABLES TO mp_app')
        ->toContain('REVOKE ALL ON TABLES FROM PUBLIC, mp_catalog');

    expect($prodCompose)->toBeString()
        ->toContain('target: prod')
        ->toContain('user: "33:33"')
        ->toContain('read_only: true')
        ->toContain('no-new-privileges:true')
        ->toContain('--database=migrate')
        ->toContain('network_mode: none');

    expect($prodEnv)->toBeString()
        ->toContain('DB_USERNAME=mp_app')
        ->toContain('DB_MIGRATE_USERNAME=mp_migrate')
        ->toContain('DB_CATALOG_USERNAME=mp_catalog')
        ->toContain('SESSION_SECURE_COOKIE=true')
        ->toContain('APP_DEBUG=false');

    expect($dockerfile)->toBeString()
        ->toContain('FROM ${PHP_APACHE_IMAGE} AS prod')
        ->toContain('php artisan package:discover --ansi')
        ->toContain('USER 33:33');

    expect($prodIni)->toBeString()
        ->toContain('opcache.validate_timestamps = 0')
        ->toContain('display_errors = Off');
});

// mp_migrate / mp_app / mp_catalog roles and their grants are PostgreSQL objects. MySQL on shared hosting has
// a single user, so this suite is skipped there; TenantIsolationTest covers the app-layer equivalent.
beforeEach(function (): void {
    if (! Dialect::isPgsql()) {
        $this->markTestSkipped('PostgreSQL-only: database role separation does not exist on MySQL.');
    }
});

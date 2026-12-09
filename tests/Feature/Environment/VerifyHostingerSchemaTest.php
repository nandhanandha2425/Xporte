<?php

use App\Support\Database\Dialect;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

it('refuses when required Hostinger production settings are not active', function (): void {
    config([
        'app.env' => 'local',
        'app.debug' => false,
        'app.key' => 'base64:'.base64_encode(random_bytes(32)),
        'marketplace.uploads.profile' => 'shared',
    ]);

    $this->artisan('app:verify-hostinger-schema')
        ->expectsOutputToContain('Set APP_ENV=production')
        ->assertFailed();
});

it('verifies a prepared MySQL or MariaDB schema and flags missing migrations', function (): void {
    if (! Dialect::isMysql()) {
        $this->markTestSkipped('Hostinger schema verification requires a MySQL or MariaDB connection.');
    }

    config([
        'app.env' => 'production',
        'app.debug' => false,
        'app.key' => 'base64:'.base64_encode(random_bytes(32)),
        'marketplace.uploads.profile' => 'shared',
    ]);

    $this->artisan('app:verify-hostinger-schema')
        ->expectsOutputToContain('The database and catalog are ready')
        ->assertSuccessful();

    $lastMigration = DB::table('migrations')->orderByDesc('id')->value('migration');
    expect($lastMigration)->toBeString();
    DB::table('migrations')->where('migration', $lastMigration)->delete();

    $this->artisan('app:verify-hostinger-schema')
        ->expectsOutputToContain('The configured database is missing migrations')
        ->assertFailed();
});

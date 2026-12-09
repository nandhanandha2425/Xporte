<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;

abstract class TestCase extends BaseTestCase
{
    /** Database tests start with the permission catalogue and the built-in roles (DatabaseSeeder). */
    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();

        // The catalog connection reads the same test database as the application connection (a separate one per
        // process when tests run in parallel), signed in as the read-only mp_catalog role.
        config(['database.connections.catalog.database' => config('database.connections.pgsql.database')]);
        DB::purge('catalog');
    }
}

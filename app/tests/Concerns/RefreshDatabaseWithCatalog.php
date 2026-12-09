<?php

namespace Tests\Concerns;

use Illuminate\Foundation\Testing\DatabaseTruncation;

/**
 * For tests that read through the catalog connection. mp_catalog uses its own database session, so it cannot see
 * rows inside the test transaction that RefreshDatabase uses: these tests commit their data instead, and the tables
 * are emptied (and the permission catalogue re-seeded) before and after each test so no rows reach other tests.
 * Settings rows come from the settings migrations and are kept.
 */
trait RefreshDatabaseWithCatalog
{
    use DatabaseTruncation;

    /** @var list<string> */
    protected array $exceptTables = ['settings'];

    protected function tearDownRefreshDatabaseWithCatalog(): void
    {
        $this->truncateTablesForAllConnections();
        $this->artisan('db:seed');
    }
}

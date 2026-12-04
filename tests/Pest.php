<?php

use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test case
|--------------------------------------------------------------------------
|
| Feature tests boot the Laravel application; unit tests stay framework-free.
| Tests that write to the database opt in to RefreshDatabase themselves, or to
| DatabaseTruncation when the read-only catalog role (a separate database
| session) must see the data (docs/plan.md §12).
|
*/

pest()->extend(TestCase::class)->in('Feature');

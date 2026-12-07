<?php

use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test case
|--------------------------------------------------------------------------
|
| Feature and browser tests boot Laravel. Unit tests stay framework-free.
| Tests that write to the database opt in to RefreshDatabase themselves, or to
| DatabaseTruncation when the read-only catalog role (a separate database
| session) must see the data (docs/plan.md §12).
|
*/

pest()->extend(TestCase::class)->in('Feature', 'Browser');

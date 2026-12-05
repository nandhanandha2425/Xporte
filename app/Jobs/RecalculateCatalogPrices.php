<?php

namespace App\Jobs;

use App\Domain\Catalog\CatalogProjector;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;

/**
 * Recalculates public catalog prices when a markup rule or rounding setting changes (docs/plan.md §7, PC-04).
 * Never alters sent or accepted quotation offers.
 */
final class RecalculateCatalogPrices implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public int $tries = 30;

    /** @return list<WithoutOverlapping> */
    public function middleware(): array
    {
        return [(new WithoutOverlapping('catalog-prices'))->releaseAfter(15)->expireAfter(360)];
    }

    public function handle(CatalogProjector $projector): void
    {
        $projector->rebuildAll();
    }
}

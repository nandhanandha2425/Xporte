<?php

namespace App\Console\Commands;

use App\Domain\Catalog\CatalogProjector;
use Illuminate\Console\Command;

class RebuildCatalog extends Command
{
    protected $signature = 'catalog:rebuild';

    protected $description = 'Rebuild the public catalog projection tables from live approved products and suppliers';

    public function handle(CatalogProjector $projector): int
    {
        $counts = $projector->rebuildAll();
        $this->info("Rebuilt public catalog: {$counts['vendors']} supplier(s), {$counts['products']} product(s).");

        return self::SUCCESS;
    }
}

<?php

use App\Models\Catalog\CatalogProduct;
use Database\Seeders\FashionCatalogSeeder;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\RefreshDatabaseWithCatalog;

/*
 * The free Render preview seeds the demo catalog on the shared profile: no ClamAV daemon, images held for review. The
 * seeder must still publish every product (the demo reviewer clears the held photos, as staff would in the queue).
 */

uses(RefreshDatabaseWithCatalog::class);

it('publishes the demo catalog when there is no ClamAV daemon', function (): void {
    Storage::fake('local');
    Storage::fake('quarantine');
    Storage::fake('public');
    config([
        'marketplace.uploads.profile' => 'shared',
        'marketplace.clamav.host' => '127.0.0.1',
        'marketplace.clamav.port' => 1,
    ]);

    $this->seed(FashionCatalogSeeder::class);

    expect(CatalogProduct::query()->count())->toBeGreaterThanOrEqual(11);
});

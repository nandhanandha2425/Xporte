<?php

use App\Models\Catalog\CatalogProduct;
use App\Models\Catalog\CatalogVendor;
use App\Settings\CatalogSettings;
use App\Support\Storefront\DisplayCurrency;
use Database\Seeders\FashionCatalogSeeder;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\RefreshDatabaseWithCatalog;

/*
 * The free Render preview seeds the demo catalog on the shared profile: no ClamAV daemon, images held for review. The
 * seeder must still publish every product (the demo reviewer clears the held photos, as staff would in the queue).
 */

uses(RefreshDatabaseWithCatalog::class);

// Settings rows survive the table truncation, so the display-currency rates the seeder writes would reach later tests.
afterEach(function (): void {
    $settings = app(CatalogSettings::class);
    $settings->display_rates = [];
    $settings->save();
});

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

    // Five suppliers carry their own showroom clip, published to the public disk; the currency switcher has rates.
    $withClip = CatalogVendor::query()->whereNotNull('video_url')->pluck('video_url');
    expect($withClip)->toHaveCount(5);
    foreach ($withClip as $url) {
        expect(Storage::disk('public')->exists(ltrim(str_replace('/storage/', '', $url), '/')))->toBeTrue();
    }
    expect(app(DisplayCurrency::class)->options())->toBe(['INR', 'AED', 'EUR', 'GBP', 'USD']);
});

<?php

use App\Domain\Catalog\CatalogProjector;
use App\Domain\Catalog\ProductSearch;
use App\Enums\OfferingType;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductOffering;
use App\Models\User;
use App\Models\Vendor;
use App\Settings\CatalogSettings;
use App\Settings\GeneralSettings;
use App\Support\Database\DatabaseContext;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\RefreshDatabaseWithCatalog;

uses(RefreshDatabaseWithCatalog::class);

it('keeps populated public storefront pages within the fifteen query budget', function (bool $signedIn): void {
    app(DatabaseContext::class)->asSystem(function (): void {
        $category = Category::factory()->create(['slug' => 'budget-catalog', 'is_featured' => true]);
        $vendor = Vendor::factory()->verified()->create(['slug' => 'budget-supplier']);
        $vendor->categories()->attach($category);

        foreach (range(1, 3) as $number) {
            $product = Product::factory()->published()->create([
                'vendor_id' => $vendor->id,
                'slug' => "budget-product-{$number}",
                'is_featured' => true,
            ]);
            $revision = $product->liveRevision()->firstOrFail();
            $revision->update(['name' => "Industrial tote {$number}", 'category_id' => $category->id]);
            ProductOffering::factory()->for($revision, 'revision')->create(['offering_type' => OfferingType::WhiteLabeling]);
            app(CatalogProjector::class)->syncProduct($product);
        }
    });

    if ($signedIn) {
        $this->actingAs(User::factory()->create());
    }

    $paths = [
        '/',
        '/products',
        '/products?q=tote&sort=moq',
        '/products/budget-product-1',
        '/categories',
        '/categories/budget-catalog',
        '/suppliers/budget-supplier',
        '/custom-manufacturing',
        '/pre-order',
        '/ready-to-ship',
        '/request-quote',
        '/request-quote?product=budget-product-1&dialog=1',
        '/become-a-supplier',
        '/about',
        '/terms',
        '/privacy',
        '/faqs',
        '/contact',
        '/robots.txt',
        '/sitemap.xml',
    ];

    $appDatabase = DB::connection();
    $catalogDatabase = DB::connection('catalog');
    $appDatabase->enableQueryLog();
    $catalogDatabase->enableQueryLog();

    foreach ($paths as $path) {
        // One HTTP request may memoize its queries, but its memoized result cannot count towards another.
        foreach ([ProductSearch::class, GeneralSettings::class, CatalogSettings::class] as $service) {
            app()->forgetInstance($service);
        }
        $appDatabase->flushQueryLog();
        $catalogDatabase->flushQueryLog();

        $this->get($path)->assertOk();

        $queries = count($appDatabase->getQueryLog()) + count($catalogDatabase->getQueryLog());
        expect($queries)->toBeLessThanOrEqual(15, "{$path} ran {$queries} queries across both connections.");
    }
})->with(['anonymous' => [false], 'signed-in buyer' => [true]]);

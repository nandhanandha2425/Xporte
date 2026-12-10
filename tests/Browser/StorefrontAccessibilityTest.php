<?php

use App\Domain\Catalog\CatalogProjector;
use App\Enums\OfferingType;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductOffering;
use App\Models\Vendor;
use App\Support\Database\DatabaseContext;
use Symfony\Component\Process\Process;
use Tests\Concerns\RefreshDatabaseWithCatalog;

uses(RefreshDatabaseWithCatalog::class)->group('browser');

const BROWSER_PRODUCT = 'Recycled cotton tote bag';
const BROWSER_PRODUCT_PATH = '/products/recycled-cotton-tote-bag';
const BROWSER_QUOTE_DIALOG = '#storefront-quote-dialog';
const BROWSER_FILTER_DIALOG = '#listing-filters';

beforeEach(function (): void {
    // Exercise the real published catalog without running upload scanning for an accessibility test.
    app(DatabaseContext::class)->asSystem(function (): void {
        $category = Category::factory()->create(['name' => 'Textiles', 'slug' => 'textiles', 'is_featured' => true]);
        $vendor = Vendor::factory()->verified()->create(['company_name' => 'Canvas Supply', 'slug' => 'canvas-supply']);
        $vendor->categories()->attach($category);

        $product = Product::factory()->published()->create([
            'vendor_id' => $vendor->id,
            'slug' => 'recycled-cotton-tote-bag',
            'is_featured' => true,
        ]);
        $revision = $product->liveRevision()->firstOrFail();
        $revision->update(['name' => BROWSER_PRODUCT, 'category_id' => $category->id]);
        ProductOffering::factory()->for($revision, 'revision')->create([
            'offering_type' => OfferingType::WhiteLabeling,
            'moq' => 250,
        ]);

        app(CatalogProjector::class)->syncProduct($product);
    });
});

it('finds no serious or critical accessibility issues on public storefront pages (UX-04)', function (int $width, int $height): void {
    $paths = [
        '/products', BROWSER_PRODUCT_PATH, '/request-quote', '/categories', '/categories/textiles',
        '/custom-manufacturing', '/pre-order', '/ready-to-ship', '/suppliers/canvas-supply', '/become-a-supplier',
        '/about', '/terms', '/privacy', '/faqs', '/contact', '/login', '/register',
    ];

    $page = visit('/')->resize($width, $height)->assertVisible('#main h1')->assertNoAccessibilityIssues();

    foreach ($paths as $path) {
        $page->navigate($path)
            ->assertVisible('#main h1')
            ->assertNoAccessibilityIssues();
    }
})->with([
    'desktop' => [1440, 900],
    'mobile' => [390, 844],
]);

it('opens an accessible quote form by keyboard and returns focus to Get Quote (UX-04)', function (int $width, int $height, string $trigger, bool $fullscreen): void {
    $page = visit(BROWSER_PRODUCT_PATH.'?offering=white_labeling')->resize($width, $height);
    $close = BROWSER_QUOTE_DIALOG.' [data-dialog-close]';

    $page->assertSee(BROWSER_PRODUCT)
        ->assertVisible($trigger)
        ->keys($trigger, 'Enter')
        ->assertVisible(BROWSER_QUOTE_DIALOG.'[open]')
        ->assertVisible('#quote-dialog-quantity')
        ->assertScript('document.querySelector("#quote-dialog-quantity").min', '250')
        ->assertScript('document.activeElement.id', 'storefront-quote-dialog-title')
        ->assertScript('Math.round(document.querySelector("#storefront-quote-dialog").getBoundingClientRect().width) === window.innerWidth', $fullscreen)
        ->assertNoAccessibilityIssues()
        ->keys('#storefront-quote-dialog-title', 'Tab')
        ->assertScript('document.activeElement.matches("#storefront-quote-dialog [data-dialog-close]")')
        ->keys($close, 'Escape')
        ->assertMissing(BROWSER_QUOTE_DIALOG)
        ->assertScript('document.activeElement.matches('.json_encode($trigger, JSON_THROW_ON_ERROR).')');
})->with([
    'desktop popup' => [1440, 900, '#ordering [data-quote-trigger]', false],
    'mobile sheet' => [390, 844, '[aria-label="Request a quotation"] [data-quote-trigger]', true],
]);

it('keeps mobile filter keyboard focus in the sheet and restores it on escape (UX-04)', function (): void {
    $trigger = '[data-dialog-open="listing-filters"]';
    $close = BROWSER_FILTER_DIALOG.' [data-dialog-close]';

    visit('/products')
        ->resize(390, 844)
        ->assertSee(BROWSER_PRODUCT)
        ->keys($trigger, 'Enter')
        ->assertVisible(BROWSER_FILTER_DIALOG.'[open]')
        ->assertScript('document.activeElement.matches("#listing-filters [data-dialog-close]")')
        ->assertNoAccessibilityIssues()
        ->keys($close, 'Tab')
        ->assertScript('document.activeElement.id', 'mobile-filter-category')
        ->keys('#mobile-filter-category', 'Escape')
        ->assertMissing(BROWSER_FILTER_DIALOG)
        ->assertScript('document.activeElement.matches('.json_encode($trigger, JSON_THROW_ON_ERROR).')');
});

it('keeps each main storefront page within 100 KB of Brotli-compressed JavaScript (UX-05)', function (): void {
    config(['app.debug' => false]);

    foreach (['/', '/products', BROWSER_PRODUCT_PATH] as $path) {
        $page = visit($path)->assertVisible('#main h1');
        $scripts = $page->script(<<<'JS'
            async () => {
                const scripts = Array.from(document.scripts).filter(script =>
                    ['', 'module', 'text/javascript', 'application/javascript'].includes(script.type));
                const urls = new Set(scripts.filter(script => script.src).map(script => script.src));
                const inline = scripts.filter(script => !script.src).map(script => script.textContent).join('\n');
                const external = await Promise.all([...urls].map(async url => {
                    const response = await fetch(url);
                    if (!response.ok) throw new Error(`Unable to read script ${url}`);
                    return await response.text();
                }));
                return [inline, ...external];
            }
            JS);
        expect($scripts)->toBeArray()->not->toBeEmpty();
        $compression = new Process(['node', '-e', <<<'JS'
            const fs = require('node:fs');
            const { brotliCompressSync, constants } = require('node:zlib');
            const scripts = JSON.parse(fs.readFileSync(0, 'utf-8'));
            const options = { params: { [constants.BROTLI_PARAM_QUALITY]: 7 } };
            process.stdout.write(String(scripts.reduce((size, script) => size + brotliCompressSync(script, options).length, 0)));
            JS], input: json_encode($scripts, JSON_THROW_ON_ERROR));
        $bytes = (int) $compression->mustRun()->getOutput();

        expect($bytes)->toBeGreaterThan(0)->toBeLessThanOrEqual(100_000, "{$path} needs {$bytes} compressed JavaScript bytes.");
    }
});

it('renders key routes without layout shifts, broken fonts, or CSP violations (UX-05)', function (): void {
    foreach (['/', '/products', BROWSER_PRODUCT_PATH, '/request-quote', '/track', '/login', '/vendor/login', '/admin/login'] as $path) {
        $page = visit($path)->resize(1440, 900)
            ->assertNoJavaScriptErrors();

        $metrics = $page->script(<<<'JS'
            async () => {
                const entries = performance.getEntriesByType('layout-shift')
                    .filter(entry => !entry.hadRecentInput)
                    .reduce((sum, entry) => sum + entry.value, 0);
                const nav = performance.getEntriesByType('navigation')[0];
                const hasFontPreload = Boolean(document.querySelector('link[rel="preload"][as="font"]'));
                return {
                    cls: entries,
                    dclMs: nav ? nav.domContentLoadedEventEnd : 0,
                    hasFontPreload,
                    cspNoncePresent: document.querySelectorAll('script[nonce]').length > 0,
                };
            }
            JS);

        expect($metrics['cls'])->toBeLessThanOrEqual(0.1, "{$path} CLS was {$metrics['cls']}")
            ->and($metrics['dclMs'])->toBeLessThanOrEqual(5000);

        if (! str_starts_with($path, '/vendor') && ! str_starts_with($path, '/admin') && $path !== '/track') {
            expect($metrics['hasFontPreload'])->toBeTrue()
                ->and($metrics['cspNoncePresent'])->toBeTrue();
        }
    }
});

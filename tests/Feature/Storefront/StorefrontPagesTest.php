<?php

use App\Domain\Accounts\SavedProducts;
use App\Models\Catalog\CatalogCategory;
use App\Models\Catalog\CatalogProduct;
use App\Models\Catalog\CatalogVendor;
use App\Models\User;
use App\Support\Database\Dialect;
use Database\Seeders\DemoCatalogSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\RefreshDatabaseWithCatalog;

/*
 * The design-checkpoint pages (docs/plan.md §9.3): Home, Product Listing, Product Details and Get Quote, rendered from
 * the demo catalog, which is published through the real workflow (upload scan, approval, catalog projection).
 */

uses(RefreshDatabaseWithCatalog::class);

// Seeds the demo catalog through the real upload-scan and approval workflow, which needs the container
// moderation pipeline. Shared hosting holds every image for staff review, so the demo cannot self-publish.
beforeEach(function (): void {
    if (! Dialect::hasModerationTooling()) {
        $this->markTestSkipped('Requires the container moderation pipeline (ClamAV, Tesseract, zbar).');
    }
});

const TOTE = 'Heavy cotton canvas tote bag, 12 oz';
const BEARING = 'Deep groove ball bearing 6205-2RS';
const BOTTLE = 'Double-wall stainless steel bottle, 750 ml';
const MAILER = 'Kraft corrugated mailer box, 3-ply';

/** Values that exist only in private supplier records or vendor price lists. */
const PRIVATE_MARKERS = [
    '@demo.invalid', 'Demo Owner', 'Demo address', 'DEMO-PRIVATE-WAREHOUSE', '9000000',
    // The tote's vendor prices (customers see them with the 12% markup: ₹132, ₹156, ₹185, ₹151, ₹167, ₹504).
    '₹118', '₹139', '₹165', '₹135', '₹149', '₹450',
];

beforeEach(function () {
    Storage::fake('local');
    Storage::fake('quarantine');
    Storage::fake('public');
    $this->seed(DemoCatalogSeeder::class);
    $this->slugs = CatalogProduct::query()->pluck('slug', 'name')->all();
});

/** @return list<string> every public page and API address of the demo catalog */
function demoCatalogPages(array $slugs): array
{
    $pages = [
        '/', '/products', '/products?q=tote&verified=1&sort=moq', '/request-quote', '/categories', '/suppliers',
        '/custom-manufacturing', '/pre-order', '/ready-to-ship', '/become-a-supplier', '/about', '/terms', '/privacy', '/faqs',
        '/contact', '/sitemap.xml', '/robots.txt',
        '/api/v1/categories', '/api/v1/products', '/api/v1/products?offering=pre_order&sort=price_asc', '/api/v1/search/suggest?q=bag',
    ];
    foreach (CatalogCategory::query()->pluck('slug') as $category) {
        $pages[] = "/categories/{$category}";
    }
    foreach (CatalogVendor::query()->pluck('slug') as $supplier) {
        $pages[] = "/suppliers/{$supplier}";
        $pages[] = "/api/v1/suppliers/{$supplier}";
    }
    foreach ($slugs as $slug) {
        $pages[] = "/products/{$slug}";
        $pages[] = "/request-quote?product={$slug}";
        $pages[] = "/request-quote?product={$slug}&dialog=1";
        $pages[] = "/api/v1/products/{$slug}";
    }

    return $pages;
}

/** The product card (`<article>`) that names the given product. */
function productCard(string $html, string $name): string
{
    $pattern = '~<article\b(?:(?!</article>).)*?'.preg_quote(e($name), '~').'(?:(?!</article>).)*</article>~s';
    expect(preg_match($pattern, $html, $card))->toBe(1, "no card for {$name}");

    return $card[0];
}

it('shows the published catalog on the home, listing and product pages', function () {
    expect($this->slugs)->toHaveCount(4);

    $home = $this->get('/')->assertOk()
        ->assertSeeInOrder(['Step inside the', 'Browse categories', 'Verified virtual showrooms', 'Shop by sourcing type', 'Products to explore'])
        ->assertSee([TOTE, BEARING, BOTTLE, MAILER, 'Bags &amp; Textiles', 'Industrial Supplies'], false);

    // The banner: a showroom video that only starts by script (no src in the page), a featured showroom card, and a
    // stats bar with real counts.
    $banner = (string) $home->getContent();
    expect($banner)->toContain('data-hero', 'data-src="'.asset('videos/showroom-hero.mp4').'"', 'Featured showroom', 'Source your way', 'Verified showrooms')
        ->and(preg_match('~<video\b[^>]*\ssrc=~', $banner))->toBe(0)
        ->and(preg_match('~data-count="4"[^>]*>4<~', $banner))->toBeGreaterThanOrEqual(1);
    expect(file_exists(public_path('videos/showroom-hero.mp4')))->toBeTrue();

    // Without an offering filter a card summarises the product: every offering type, the full price range and the
    // lowest minimum order. Filtered by an offering, it shows only that offering's terms.
    expect(productCard((string) $home->getContent(), TOTE))
        ->toContain('Custom Manufacturing', 'Ready to Ship', '₹132 – ₹185', 'Min. order from 100 pieces');

    $listing = $this->get('/products')->assertOk()
        ->assertSee(['4 products', 'Indicative prices per unit, excluding GST', TOTE, BEARING, BOTTLE, MAILER]);
    expect(productCard((string) $listing->getContent(), TOTE))
        ->toContain('Custom Manufacturing', 'Ready to Ship', '₹132 – ₹185', 'Min. order from 100 pieces');

    $readyToShip = (string) $this->get('/products?offering=ready_to_ship')->assertOk()->getContent();
    expect(productCard($readyToShip, TOTE))
        ->toContain('Ready to Ship', '₹151 – ₹167', 'Min. order 100 pieces')
        ->not->toContain('Custom Manufacturing');

    $tote = $this->slugs[TOTE];
    $this->get("/products/{$tote}")->assertOk()
        ->assertSee([TOTE, 'Coastal Weaves', 'Verified supplier', 'Sourcing options', 'Volume pricing', '100 – 499 pieces', '500+ pieces'])
        ->assertSee('<link rel="canonical" href="'.url("/products/{$tote}").'">', false)
        ->assertSee('<script type="application/ld+json">', false)
        ->assertSee('href="'.e(url('/request-quote?product='.$tote.'&offering=ready_to_ship')).'"', false);

    $this->get("/products/{$tote}?offering=white_labeling")->assertOk()
        ->assertSee(['Customization options', 'Screen print, one colour, one side', 'Samples', '₹504']);

    $this->get('/products/not-a-product')->assertNotFound();
});

it('filters, searches and sorts the listing', function () {
    $filters = [
        'offering=ready_to_ship' => [TOTE, BEARING, MAILER],
        'offering=pre_order' => [BEARING, BOTTLE],
        'q=bottle' => [BOTTLE],
        'q=Greenfold' => [MAILER], // supplier name
        'category=packaging' => [MAILER], // parent category
        'category=tote-bags' => [TOTE],
        'verified=1' => [TOTE, BEARING, MAILER],
        'max_moq=150' => [TOTE, BEARING],
        'min_price=200' => [BOTTLE],
        'category=not-a-category' => [],
    ];
    foreach ($filters as $query => $shown) {
        $html = (string) $this->get("/products?{$query}")->assertOk()->getContent();
        foreach ([TOTE, BEARING, BOTTLE, MAILER] as $name) {
            expect(str_contains($html, e($name)))->toBe(in_array($name, $shown, true), "{$name} for ?{$query}");
        }
    }

    $this->get('/products?sort=price_asc')->assertSeeInOrder([MAILER, BEARING, TOTE, BOTTLE]);
    $this->get('/products?sort=price_desc')->assertSeeInOrder([BOTTLE, TOTE, BEARING, MAILER]);
    // The tote and the bearing both start at 100 pieces, so only their place before the others is fixed.
    $this->get('/products?sort=moq')->assertSeeInOrder([TOTE, MAILER, BOTTLE])->assertSeeInOrder([BEARING, MAILER, BOTTLE]);
});

it('shows price on request for a selected unpriced offering', function () {
    $product = CatalogProduct::query()->where('slug', $this->slugs[TOTE])->sole();
    DB::table('catalog_product_offerings')
        ->where('product_id', $product->product_id)
        ->where('offering_type', 'ready_to_ship')
        ->update(['price_min' => null, 'price_max' => null, 'price_tiers' => '[]']);

    $listing = (string) $this->get('/products?offering=ready_to_ship')->assertOk()->getContent();
    expect(productCard($listing, TOTE))
        ->toContain('Ready to Ship', 'Price on request', 'Min. order 100 pieces')
        ->not->toContain('₹132');

    $otherOffering = (string) $this->get('/products?offering=white_labeling')->assertOk()->getContent();
    expect(productCard($otherOffering, TOTE))->toContain('Custom Manufacturing', '₹132 – ₹185');
});

it('shows the Get Quote form as a page and as a dialog fragment', function () {
    $tote = $this->slugs[TOTE];

    $this->get('/request-quote')->assertOk()
        ->assertSee(['Get a quotation', 'Product needed', 'Delivery state or UT', 'Mobile number']);

    $fragment = $this->get("/request-quote?product={$tote}&offering=white_labeling&dialog=1")->assertOk();
    expect($fragment->getContent())->not->toContain('<html')->toContain('data-quote-fragment');
    $fragment->assertSee([TOTE, 'Sourcing type', 'Ready to Ship', 'Custom Manufacturing', 'Minimum order 500 pieces', 'Colour', 'Size', 'Natural']);

    $this->get('/request-quote?product=not-a-product')->assertNotFound();
});

it('never shows supplier contact details, stock locations or vendor prices', function () {
    foreach (demoCatalogPages($this->slugs) as $page) {
        $html = $this->get($page)->assertOk()->getContent();
        foreach (PRIVATE_MARKERS as $marker) {
            expect(str_contains((string) $html, $marker))->toBeFalse("{$marker} appears on {$page}");
        }
    }
});

// UX-05: at most 15 database queries per public page (docs/plan.md §9.3), for guests and for signed-in customers,
// whose pages also look up their wishlist.
it('serves each public page within the query budget', function (bool $signedIn) {
    $pages = demoCatalogPages($this->slugs);
    if ($signedIn) {
        $customer = User::factory()->create()->fresh();
        app(SavedProducts::class)->toggle($customer, CatalogProduct::query()->where('slug', $this->slugs[TOTE])->sole());
        $this->actingAs($customer);
        $pages[] = '/wishlist';
        $pages[] = '/account';
    }

    foreach ($pages as $page) {
        DB::connection()->flushQueryLog();
        DB::connection()->enableQueryLog();
        DB::connection('catalog')->flushQueryLog();
        DB::connection('catalog')->enableQueryLog();

        $this->get($page)->assertOk();

        $count = count(DB::connection()->getQueryLog()) + count(DB::connection('catalog')->getQueryLog());
        expect($count)->toBeLessThanOrEqual(15, "{$page} ran {$count} queries");
    }
})->with(['guest' => [false], 'customer' => [true]]);

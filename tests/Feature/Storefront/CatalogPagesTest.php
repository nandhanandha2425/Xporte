<?php

use App\Domain\Products\RevisionService;
use App\Models\Catalog\CatalogCategory;
use App\Models\Catalog\CatalogProduct;
use App\Models\Catalog\CatalogVendor;
use App\Models\Product;
use App\Models\User;
use App\Support\Database\Dialect;
use Database\Seeders\DemoCatalogSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\RefreshDatabaseWithCatalog;
use Tests\Support\SiteCrawler;

/*
 * The catalog pages added after the design checkpoint (docs/plan.md §9.3): Product Categories, each category page,
 * the three sourcing-type pages and supplier profiles; search tags, structured data, the sitemap and robots.txt
 * (UX-01); and the same filters through the public API (UX-02).
 */

uses(RefreshDatabaseWithCatalog::class);

// The public catalog here is built from uploaded images that must pass the container moderation pipeline before
// they can be published. Shared hosting holds every image for staff review instead, so the auto-approved fixtures
// this suite relies on cannot exist there.
beforeEach(function (): void {
    if (! Dialect::hasModerationTooling()) {
        $this->markTestSkipped('Requires the container moderation pipeline (ClamAV, Tesseract, zbar).');
    }
});

const CATALOG_TOTE = 'Heavy cotton canvas tote bag, 12 oz';
const CATALOG_BEARING = 'Deep groove ball bearing 6205-2RS';
const CATALOG_BOTTLE = 'Double-wall stainless steel bottle, 750 ml';
const CATALOG_MAILER = 'Kraft corrugated mailer box, 3-ply';
const CATALOG_ALL = [CATALOG_TOTE, CATALOG_BEARING, CATALOG_BOTTLE, CATALOG_MAILER];

beforeEach(function () {
    Storage::fake('local');
    Storage::fake('quarantine');
    Storage::fake('public');
    $this->seed(DemoCatalogSeeder::class);
    $this->slugs = CatalogProduct::query()->pluck('slug', 'name')->all();
});

/** Fails unless the page shows exactly these demo products. */
function expectProducts(string $html, array $shown, string $page): void
{
    foreach (CATALOG_ALL as $name) {
        expect(str_contains($html, e($name)))->toBe(in_array($name, $shown, true), "{$name} on {$page}");
    }
}

it('lists every category with its subcategories and product counts', function () {
    $page = $this->get('/categories')->assertOk()
        ->assertSee(['Product categories', 'Bags &amp; Textiles', 'Tote Bags', 'Pouches', 'Packaging', 'Corrugated Boxes', 'Drinkware', 'Industrial Supplies'], false)
        ->assertSee('href="'.route('storefront.categories.show', ['slug' => 'tote-bags']).'"', false);

    // Each demo category has one product, filed under its first subcategory.
    expect(substr_count((string) $page->getContent(), '1 product<'))->toBe(8)
        ->and(substr_count((string) $page->getContent(), '0 products<'))->toBe(4);
});

it('shows a page for each category, including its subcategories and filters', function () {
    $packaging = $this->get('/categories/packaging')->assertOk()
        ->assertSee(['Packaging', 'Corrugated Boxes', 'Paper Bags'])
        ->assertSee('<link rel="canonical" href="'.route('storefront.categories.show', ['slug' => 'packaging']).'">', false)
        ->assertSee('href="'.route('storefront.categories.index').'"', false);
    expectProducts((string) $packaging->getContent(), [CATALOG_MAILER], '/categories/packaging');

    // The search bar's category picker names the category being browsed, and the plain select stays as its real field.
    $scope = (string) $this->get('/categories/packaging')->assertOk()->assertSee(['data-scope-button', 'data-scope-panel', 'name="category"'], false)->getContent();
    expect(preg_match('~data-scope-label>\s*Packaging\s*<~', $scope))->toBe(1)
        ->and(preg_match('~<option value="packaging" selected>~', $scope))->toBe(1)
        ->and(preg_match('~data-value="packaging"[^>]*aria-selected="true"~', $scope))->toBe(1);

    expectProducts((string) $this->get('/categories/tote-bags')->assertOk()->getContent(), [CATALOG_TOTE], '/categories/tote-bags');
    expectProducts((string) $this->get('/categories/pouches')->assertOk()->assertSee('No products available yet')->getContent(), [], '/categories/pouches');

    // Customers can narrow a category page further; a filtered page is not indexed.
    $filtered = $this->get('/categories/bags-textiles?offering=pre_order')->assertOk()
        ->assertSee('<meta name="robots" content="noindex, follow">', false);
    expectProducts((string) $filtered->getContent(), [], 'filtered category');

    $this->get('/categories/not-a-category')->assertNotFound();
});

it('shows each sourcing type on its own page', function () {
    $pages = [
        '/custom-manufacturing' => [CATALOG_TOTE, CATALOG_BOTTLE, CATALOG_MAILER],
        '/pre-order' => [CATALOG_BEARING, CATALOG_BOTTLE],
        '/ready-to-ship' => [CATALOG_TOTE, CATALOG_BEARING, CATALOG_MAILER],
        '/ready-to-ship?max_moq=150' => [CATALOG_TOTE, CATALOG_BEARING],
    ];
    foreach ($pages as $page => $shown) {
        expectProducts((string) $this->get($page)->assertOk()->getContent(), $shown, $page);
    }

    $landing = (string) $this->get('/custom-manufacturing')
        ->assertSee(['Sourcing type', 'Custom Manufacturing', 'Choose a base product', 'One quotation, one team'])
        ->getContent();
    expect(preg_match('~href="'.preg_quote(url('/custom-manufacturing'), '~').'"\s+aria-current="page"~', $landing))->toBe(1);
    // The sourcing type is fixed by the page, so it is not offered as a filter there.
    $this->get('/pre-order')->assertDontSee('name="offering"', false);

    $this->get('/white_labeling')->assertNotFound();
    // The old address keeps working for links already shared.
    $this->get('/white-labeling')->assertStatus(301)->assertRedirect('/custom-manufacturing');
    $this->get('/products?offering=pre_order')->assertOk(); // the listing filter still works
});

it('lists every supplier as a card that opens their products', function () {
    $page = $this->get('/suppliers')->assertOk()
        ->assertSee(['Suppliers', '4 suppliers', 'Coastal Weaves', 'Greenfold Packaging', 'Orbit Precision Components', 'Sundial Housewares', 'Verified', 'View products', 'India'])
        ->assertSee('<link rel="canonical" href="'.route('storefront.suppliers.index').'">', false);
    $html = (string) $page->getContent();

    // Each card links to the supplier profile and shows a photo of one of their own products as its cover.
    foreach (CatalogVendor::query()->get(['vendor_id', 'slug']) as $vendor) {
        expect($html)->toContain('href="'.route('storefront.suppliers.show', ['slug' => $vendor->slug]).'"');
        $own = collect(CatalogProduct::query()->where('vendor_id', $vendor->vendor_id)->get(['images']))->pluck('images')->flatten(1)->pluck('url');
        expect($own->contains(fn (string $url): bool => str_contains($html, 'src="'.$url.'"')))->toBeTrue("cover for {$vendor->slug}");
    }
    // Verified suppliers come first.
    expect(strpos($html, 'Sundial Housewares'))->toBeGreaterThan(strpos($html, 'Orbit Precision Components'));

    // The company video is not loaded until someone presses play.
    $withVideo = CatalogVendor::query()->firstOrFail();
    DB::table('catalog_vendors')->where('vendor_id', $withVideo->vendor_id)->update(['youtube_video_id' => 'AbCdEfGh123']);
    // The card is marked to play it while on screen (by script), and the page itself contains no player or YouTube address.
    $cards = (string) $this->get('/suppliers')->assertSee(['data-supplier-video="AbCdEfGh123"', 'data-card-video="AbCdEfGh123"'], false)
        ->assertDontSee('youtube-nocookie.com/embed/AbCdEfGh123', false)->getContent();
    expect(substr_count($cards, 'data-card-video='))->toBe(1)->and(preg_match('~<iframe[^>]*\ssrc=~', $cards))->toBe(0); // the popup player has no address until play is pressed

    $this->get('/suppliers?page=9')->assertOk()->assertSee('No suppliers yet');
});

it('shows supplier profiles with their products and links to them from product pages', function () {
    $supplier = CatalogVendor::query()->where('display_name', 'Coastal Weaves')->sole();

    $profile = $this->get("/suppliers/{$supplier->slug}")->assertOk()
        ->assertSee(['Supplier profile', 'Coastal Weaves', 'Verified supplier', 'Products from Coastal Weaves', 'Bags &amp; Textiles'], false)
        ->assertSee('"@type":"Organization"', false);
    expectProducts((string) $profile->getContent(), [CATALOG_TOTE], "/suppliers/{$supplier->slug}");

    $this->get('/products/'.$this->slugs[CATALOG_TOTE])
        ->assertSee('href="'.route('storefront.suppliers.show', ['slug' => $supplier->slug]).'"', false)
        ->assertSee('href="'.route('storefront.categories.show', ['slug' => 'bags-textiles']).'"', false);

    $this->get('/suppliers/not-a-supplier')->assertNotFound();
});

it('gives every public page search tags and valid structured data (UX-01)', function () {
    $responses = SiteCrawler::crawl($this, ['/', '/sitemap.xml', '/request-quote']);
    $checked = 0;

    foreach ($responses as $path => $response) {
        $type = (string) $response->headers->get('Content-Type');
        if (! $response->isOk() || ! str_contains($type, 'html')) {
            continue;
        }

        $html = (string) $response->getContent();
        preg_match_all('~<script type="application/ld\+json">(.*?)</script>~s', $html, $scripts);
        foreach ($scripts[1] as $json) {
            $data = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
            expect($data['@context'] ?? null)->toBe('https://schema.org', "JSON-LD context on {$path}")
                ->and($data['@type'] ?? null)->toBeString("JSON-LD type on {$path}");
        }

        $private = str_contains((string) $response->headers->get('X-Robots-Tag'), 'noindex');
        if ($private) {
            continue; // sign-in and account pages: never indexed
        }
        $checked++;
        foreach (['<meta name="description" content="', '<link rel="canonical" href="', '<meta property="og:title" content="', '<meta property="og:description" content="', '<meta property="og:image" content="', '<meta name="twitter:card" content="summary_large_image">'] as $tag) {
            expect($html)->toContain($tag);
        }
        $indexable = ! str_contains($html, '<meta name="robots" content="noindex');
        if ($indexable && $path !== '/') {
            expect($scripts[1])->not->toBeEmpty("{$path} has no breadcrumb data");
            expect(implode('', $scripts[1]))->toContain('"@type":"BreadcrumbList"');
        }
    }
    expect($checked)->toBeGreaterThan(25);

    foreach ($this->slugs as $slug) {
        $html = (string) $responses["/products/{$slug}"]->getContent();
        expect($html)->toContain('"@type":"Product"', '"@type":"BreadcrumbList"', '"priceCurrency":"INR"');
    }
    expect((string) $responses['/']->getContent())->toContain('"@type":"WebSite"', '"@type":"Organization"', '"@type":"SearchAction"');
});

it('lists only published products, suppliers and pages in the sitemap (UX-01)', function () {
    $locations = function (): array {
        $xml = simplexml_load_string((string) $this->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8')->getContent());
        expect($xml)->not->toBeFalse();
        $urls = [];
        foreach ($xml->url as $url) {
            $urls[] = (string) $url->loc;
        }

        return $urls;
    };

    $expected = [
        route('home'), route('storefront.products.index'), route('storefront.categories.index'), route('storefront.suppliers.index'), route('storefront.become-supplier'),
        route('storefront.about'), route('storefront.faqs'), route('storefront.contact'),
        route('storefront.terms'), route('storefront.privacy'), // the demo catalog publishes sample versions
        url('/custom-manufacturing'), url('/pre-order'), url('/ready-to-ship'),
        ...CatalogCategory::query()->pluck('slug')->map(fn (string $slug) => route('storefront.categories.show', ['slug' => $slug]))->all(),
        ...CatalogVendor::query()->pluck('slug')->map(fn (string $slug) => route('storefront.suppliers.show', ['slug' => $slug]))->all(),
        ...array_map(fn (string $slug) => route('storefront.products.show', ['slug' => $slug]), array_values($this->slugs)),
    ];
    $listed = $locations();
    sort($listed);
    sort($expected);
    expect($listed)->toBe($expected);

    // A product taken off sale leaves the sitemap with the catalog copy.
    $reviewer = User::query()->where('email', 'catalog.reviewer@demo.invalid')->sole();
    app(RevisionService::class)->setPublished($reviewer, Product::query()->where('slug', $this->slugs[CATALOG_BOTTLE])->sole(), false, 'Out of season');
    expect($locations())->not->toContain(route('storefront.products.show', ['slug' => $this->slugs[CATALOG_BOTTLE]]))
        ->toContain(route('storefront.products.show', ['slug' => $this->slugs[CATALOG_TOTE]]));
});

it('keeps crawlers out of non-production copies and private areas', function () {
    $development = $this->get('/robots.txt')->assertOk()->assertHeader('Content-Type', 'text/plain; charset=UTF-8');
    expect($development->getContent())->toBe("User-agent: *\nDisallow: /\n");

    app()->detectEnvironment(fn () => 'production');
    $robots = (string) $this->get('/robots.txt')->assertOk()->getContent();
    app()->detectEnvironment(fn () => 'testing');

    expect($robots)->toContain("Disallow: /admin\n", "Disallow: /vendor\n", "Disallow: /account\n", "Disallow: /api/\n", 'Sitemap: '.route('sitemap'))
        ->not->toContain("Disallow: /\n");
});

it('filters products through the API the same way as the website (UX-02)', function () {
    $filters = [
        'offering=ready_to_ship' => [CATALOG_TOTE, CATALOG_BEARING, CATALOG_MAILER],
        'offering=white_labeling' => [CATALOG_TOTE, CATALOG_BOTTLE, CATALOG_MAILER],
        'q=bottle' => [CATALOG_BOTTLE],
        'q=Greenfold' => [CATALOG_MAILER],
        'category=packaging' => [CATALOG_MAILER],
        'category=tote-bags' => [CATALOG_TOTE],
        'supplier=coastal-weaves' => [CATALOG_TOTE],
        'verified=1' => [CATALOG_TOTE, CATALOG_BEARING, CATALOG_MAILER],
        'max_moq=150' => [CATALOG_TOTE, CATALOG_BEARING],
        'min_price=200' => [CATALOG_BOTTLE],
        'max_price=1' => [],
        'origin=IN' => CATALOG_ALL,
        'origin=CN' => [],
        'min_price=500&max_price=100' => [], // an impossible range
        'offering=not-a-type&max_moq=abc' => CATALOG_ALL, // invalid values are ignored
    ];
    foreach ($filters as $query => $shown) {
        $names = $this->getJson("/api/v1/products?{$query}")->assertOk()->json('data.*.name');
        sort($names);
        $expected = $shown;
        sort($expected);
        expect($names)->toBe($expected, "/api/v1/products?{$query}");

        // The website shows the same products for the same filters.
        expectProducts((string) $this->get("/products?{$query}")->assertOk()->getContent(), $shown, "/products?{$query}");
    }

    expect($this->getJson('/api/v1/products?sort=price_asc')->json('data.*.name'))->toBe([CATALOG_MAILER, CATALOG_BEARING, CATALOG_TOTE, CATALOG_BOTTLE])
        ->and($this->getJson('/api/v1/products?sort=price_desc')->json('data.*.name'))->toBe([CATALOG_BOTTLE, CATALOG_TOTE, CATALOG_BEARING, CATALOG_MAILER]);

    $page = $this->getJson('/api/v1/products?per_page=3&page=2&offering=ready_to_ship')->assertOk();
    expect($page->json('meta.total'))->toBe(4 - 1)
        ->and($page->json('data'))->toHaveCount(0)
        ->and($this->getJson('/api/v1/products?per_page=99')->json('meta.per_page'))->toBe(48);
    expect($this->getJson('/api/v1/products?per_page=2&verified=1')->json('links.next'))->toContain('verified=1', 'per_page=2', 'page=2');

    // Suggestions as a customer types, narrowed to a category when one is chosen.
    expect($this->getJson('/api/v1/search/suggest?q=bag')->json('data.categories.*.name'))->toContain('Tote Bags', 'Paper Bags')
        ->and($this->getJson('/api/v1/search/suggest?q=tote')->json('data.products.*.name'))->toBe([CATALOG_TOTE])
        ->and($this->getJson('/api/v1/search/suggest?q=tote&category=packaging')->json('data.products'))->toBe([])
        ->and($this->getJson('/api/v1/search/suggest?q=coastal')->json('data.suppliers.*.name'))->toBe(['Coastal Weaves'])
        ->and($this->getJson('/api/v1/search/suggest?q=50%25')->assertOk()->json('data.products'))->toBe([]);
});

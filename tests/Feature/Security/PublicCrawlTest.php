<?php

use App\Domain\Accounts\SavedProducts;
use App\Domain\Catalog\CatalogProjector;
use App\Enums\YoutubeVideoStatus;
use App\Models\Catalog\CatalogProduct;
use App\Models\Catalog\CatalogVendor;
use App\Models\User;
use App\Models\Vendor;
use App\Models\YoutubeVideo;
use App\Support\Database\Dialect;
use Database\Seeders\DemoCatalogSeeder;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\RefreshDatabaseWithCatalog;
use Tests\Support\SiteCrawler;

/*
 * PV-04 and PV-09 (docs/plan.md §12): a crawl of the whole customer website, following every link from the home page
 * and every address in the sitemap, plus the public API and the quote form, as a guest and as a signed-in customer.
 * Marker values planted in private supplier records (contact details, address, GSTIN), vendor price lists, the markup
 * rule and stock locations never appear in a page, its JSON-LD or sharing tags, or an API response. Supplier names
 * and approved videos do; a video hidden by moderation does not.
 */

uses(RefreshDatabaseWithCatalog::class);

// These flows upload files and publish them, which requires the ClamAV/OCR pipeline in the container image.
// Shared hosting has no such pipeline: images are held for staff review instead (UPLOAD_MODERATION_PROFILE=shared),
// so the auto-clean path asserted here cannot occur there. Skipped rather than weakened.
beforeEach(function (): void {
    if (! Dialect::hasModerationTooling()) {
        $this->markTestSkipped('Requires the container moderation pipeline (ClamAV, Tesseract, zbar).');
    }
});

const CRAWL_MARKERS = [
    // Supplier contact details and address, from the demo catalog and planted below.
    '@demo.invalid', 'Demo Owner', 'Demo address', '9000000', '9811122233', 'PV04 Unit 7', '27PVFOR0000Z1Z9',
    // Stock location and the markup rule's notes.
    'DEMO-PRIVATE-WAREHOUSE', 'Demo catalog default markup',
    // The tote's vendor prices (customers see them with the 12% markup).
    '₹118', '₹139', '₹165', '₹135', '₹149', '₹450', '118.00', '139.00', '165.00', '135.00', '149.00', '450.00',
    // A video that moderation hid.
    'PV09Hidden1',
];

beforeEach(function () {
    Storage::fake('local');
    Storage::fake('quarantine');
    Storage::fake('public');
    $this->seed(DemoCatalogSeeder::class);

    // Plant private details on every supplier, an approved video on one and a hidden video on another.
    $vendors = Vendor::query()->orderBy('id')->get();
    foreach ($vendors as $vendor) {
        $vendor->forceFill(['whatsapp' => '9811122233', 'address_line2' => 'PV04 Unit 7, Hidden Lane', 'gstin' => '27PVFOR0000Z1Z9'])->save();
    }
    $videos = ['PV09Approve' => YoutubeVideoStatus::Approved, 'PV09Hidden1' => YoutubeVideoStatus::Hidden];
    foreach (array_keys($videos) as $index => $videoId) {
        (new YoutubeVideo)->forceFill([
            'video_id' => $videoId,
            'title' => 'Factory tour',
            'channel_title' => 'Fixture channel',
            'status' => $videos[$videoId],
            'is_public' => true,
            'is_embeddable' => true,
            'last_checked_at' => now(),
            'approved_at' => now(),
        ])->save();
        $vendors[$index]->forceFill(['youtube_video_id' => $videoId])->save();
    }
    $projector = app(CatalogProjector::class);
    $vendors->each(fn (Vendor $vendor) => $projector->syncVendor($vendor));

    $this->withVideo = CatalogVendor::query()->where('vendor_id', $vendors[0]->id)->sole();
    $this->hiddenVideo = CatalogVendor::query()->where('vendor_id', $vendors[1]->id)->sole();
    $this->slugs = CatalogProduct::query()->orderBy('slug')->pluck('slug')->all();
});

/** @return list<string> */
function crawlStart(array $productSlugs, array $supplierSlugs): array
{
    $start = ['/', '/sitemap.xml', '/robots.txt', '/request-quote', '/api/v1/categories', '/api/v1/products', '/api/v1/search/suggest?q=bo'];
    foreach ($productSlugs as $slug) {
        $start[] = "/request-quote?product={$slug}&dialog=1";
        $start[] = "/api/v1/products/{$slug}";
    }
    foreach ($supplierSlugs as $slug) {
        $start[] = "/api/v1/suppliers/{$slug}";
    }

    return $start;
}

it('never shows private supplier details, vendor prices, markup or stock locations anywhere on the site', function (bool $signedIn) {
    if ($signedIn) {
        $customer = User::factory()->create()->fresh();
        app(SavedProducts::class)->toggle($customer, CatalogProduct::query()->where('slug', $this->slugs[0])->sole());
        $this->actingAs($customer);
    }

    // The markers really are in the private records, so finding none on the site means something.
    expect(Vendor::query()->where('whatsapp', '9811122233')->where('gstin', '27PVFOR0000Z1Z9')->count())->toBe(Vendor::query()->count())
        ->and(Vendor::query()->where('business_email', 'like', '%@demo.invalid')->count())->toBe(Vendor::query()->count());

    $responses = SiteCrawler::crawl($this, crawlStart($this->slugs, CatalogVendor::query()->pluck('slug')->all()));

    // The crawl reached every kind of public page, including the signed-in customer's wishlist and account.
    $paths = array_keys($responses);
    foreach (['/categories', '/custom-manufacturing', '/pre-order', '/ready-to-ship', '/become-a-supplier', '/about', '/faqs', '/contact', '/terms', '/privacy'] as $page) {
        expect($paths)->toContain($page);
    }
    expect(count(array_filter($paths, fn (string $path): bool => str_starts_with($path, '/products/'))))->toBeGreaterThanOrEqual(count($this->slugs))
        ->and(count(array_filter($paths, fn (string $path): bool => str_starts_with($path, '/suppliers/'))))->toBe(CatalogVendor::query()->count())
        ->and(count(array_filter($paths, fn (string $path): bool => str_starts_with($path, '/categories/'))))->toBeGreaterThanOrEqual(8);
    if ($signedIn) {
        expect($paths)->toContain('/wishlist', '/account');
        expect((string) $responses['/wishlist']->getContent())->toContain('1 saved product');
    }

    foreach ($responses as $path => $response) {
        expect($response->getStatusCode())->toBeIn([200, 301, 302], "{$path} answered {$response->getStatusCode()}");
        $content = (string) $response->getContent();
        foreach (CRAWL_MARKERS as $marker) {
            expect(str_contains($content, $marker))->toBeFalse("{$marker} appears on {$path}");
        }
    }
})->with(['guest' => [false], 'customer' => [true]]);

it('shows supplier names and approved videos, and hides videos moderation removed (PV-09)', function () {
    $supplier = $this->get("/suppliers/{$this->withVideo->slug}")->assertOk()
        ->assertSee($this->withVideo->display_name)
        ->assertSee('https://www.youtube-nocookie.com/embed/PV09Approve?rel=0', false);
    expect((string) $supplier->getContent())->not->toContain('youtube.com/embed/'); // only the privacy-enhanced domain

    $product = CatalogProduct::query()->where('vendor_id', $this->withVideo->vendor_id)->firstOrFail();
    $this->get("/products/{$product->slug}")->assertOk()
        ->assertSee([$product->name, $this->withVideo->display_name, 'Supplier video'])
        ->assertSee('youtube-nocookie.com/embed/PV09Approve', false);

    $this->get("/suppliers/{$this->hiddenVideo->slug}")->assertOk()
        ->assertSee($this->hiddenVideo->display_name)
        ->assertDontSee('youtube-nocookie.com', false);

    $this->getJson("/api/v1/suppliers/{$this->withVideo->slug}")->assertOk()
        ->assertJsonPath('data.name', $this->withVideo->display_name)
        ->assertJsonPath('data.youtube_video_id', 'PV09Approve');
    $this->getJson("/api/v1/suppliers/{$this->hiddenVideo->slug}")->assertOk()
        ->assertJsonPath('data.youtube_video_id', null);

    // Every published product names its supplier.
    foreach (CatalogProduct::query()->with('vendor:vendor_id,display_name')->get(['product_id', 'vendor_id', 'slug']) as $row) {
        $this->get("/products/{$row->slug}")->assertSee($row->vendor->display_name);
    }
});

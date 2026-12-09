<?php

use App\Domain\Products\RevisionService;
use App\Models\Catalog\CatalogProduct;
use App\Models\CmsPage;
use App\Models\Product;
use App\Models\ProductRevision;
use App\Models\User;
use App\Support\Database\Dialect;
use Database\Seeders\DemoCatalogSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\RefreshDatabaseWithCatalog;

/*
 * HTML cleaning and XSS hardening (docs/plan.md §11 Phase 6, §5 level 3): content page bodies and product descriptions
 * are cleaned when saved and again when they are read, so markup written straight into the database cannot reach the
 * storefront or the public API, while ordinary formatting survives.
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

const HTML_CLEANING_TOTE = 'Heavy cotton canvas tote bag, 12 oz';

/** Dangerous markup wrapped around formatting that must survive cleaning. */
function htmlCleaningPayload(): string
{
    return '<p>Safe paragraph with <strong>bold text</strong> and a <a href="https://example.test/safe">safe link</a>.</p>'
        .'<ul><li>First safe item</li><li>Second safe item</li></ul>'
        .'<script>alert("script")</script>'
        .'<img src="x" onerror="alert(\'image\')">'
        .'<a href="javascript:alert(\'link\')">bad link</a>'
        .'<iframe src="https://evil.test"></iframe>'
        .'<svg onload="alert(\'svg\')"><circle /></svg>'
        .'<style>body { display: none; }</style>';
}

/** Fails unless the dangerous markup is gone and the safe formatting is still there. */
function assertHtmlCleaned(string $html, string $where): void
{
    $lower = strtolower($html);
    foreach (['<script>alert', '<iframe', '<circle', '<svg onload', '<style>body', 'onerror', 'onload', 'javascript:'] as $danger) {
        expect(str_contains($lower, $danger))->toBeFalse("{$danger} survived on {$where}");
    }

    expect($html)->toContain(
        'Safe paragraph with <strong>bold text</strong>',
        '<ul><li>First safe item</li><li>Second safe item</li></ul>',
        'https://example.test/safe',
    );
}

beforeEach(function () {
    Storage::fake('local');
    Storage::fake('quarantine');
    Storage::fake('public');
    $this->seed(DemoCatalogSeeder::class);
    $this->toteSlug = (string) CatalogProduct::query()->where('name', HTML_CLEANING_TOTE)->value('slug');
});

it('cleans malicious content page HTML again on the way out', function () {
    CmsPage::query()->create([
        'slug' => 'about',
        'title' => 'About us',
        'body' => htmlCleaningPayload(),
        'is_published' => true,
        'published_at' => now(),
    ]);
    CmsPage::query()->create([
        'slug' => 'security-notice',
        'title' => 'Security notice',
        'body' => htmlCleaningPayload(),
        'is_published' => true,
        'published_at' => now(),
    ]);

    $about = (string) $this->get('/about')->assertOk()->assertSee('About us')->getContent();
    assertHtmlCleaned($about, '/about');

    $page = (string) $this->get('/pages/security-notice')->assertOk()->assertSee('Security notice')->getContent();
    assertHtmlCleaned($page, '/pages/security-notice');

    $this->get('/pages/about')->assertStatus(301)->assertRedirect('/about');
});

it('cleans malicious catalog product HTML on the page and in the public API', function () {
    // Written straight into the projection, so the projector's cleaning on save never ran.
    DB::table('catalog_products')->where('slug', $this->toteSlug)->update([
        'description_html' => htmlCleaningPayload(),
        'updated_at' => now(),
    ]);

    $page = (string) $this->get('/products/'.$this->toteSlug)->assertOk()->assertSee('Product details')->getContent();
    assertHtmlCleaned($page, '/products/'.$this->toteSlug);

    $description = $this->getJson('/api/v1/products/'.$this->toteSlug)->assertOk()->json('data.description_html');
    expect($description)->toBeString();
    assertHtmlCleaned((string) $description, '/api/v1/products/'.$this->toteSlug);
});

it('cleans product revision descriptions when a draft is saved', function () {
    $product = Product::query()->where('slug', $this->toteSlug)->sole();
    $owner = User::query()->where('vendor_id', $product->vendor_id)->sole();
    $revisions = app(RevisionService::class);

    $draft = $revisions->openWorkingRevision($owner, $product);
    $revisions->saveDraft($owner, $draft, ['description' => htmlCleaningPayload()]);

    $stored = (string) ProductRevision::query()->whereKey($draft->id)->value('description');
    assertHtmlCleaned($stored, 'saved revision description');
});

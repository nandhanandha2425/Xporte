<?php

use App\Models\Catalog\CatalogBanner;
use App\Models\Catalog\CatalogCategory;
use App\Support\Database\Dialect;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\RefreshDatabaseWithCatalog;

/*
 * PV-01 (rows): the catalog role sees only what is live on the website. Inactive categories, unpublished pages and
 * FAQs, banners and announcements outside their dates, and vendor-only announcements stay invisible to it, even
 * though the application role can read them. The data is committed, since the catalog role uses its own session.
 */

uses(RefreshDatabaseWithCatalog::class);

beforeEach(function () {
    $now = now();
    DB::table('categories')->insert([
        ['name' => 'Bags', 'slug' => 'bags', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
        ['name' => 'Retired', 'slug' => 'retired', 'is_active' => false, 'created_at' => $now, 'updated_at' => $now],
    ]);
    DB::table('banners')->insert([
        ['title' => 'Live', 'image_path' => 'b/live.webp', 'is_active' => true, 'starts_at' => null, 'ends_at' => null],
        ['title' => 'Switched off', 'image_path' => 'b/off.webp', 'is_active' => false, 'starts_at' => null, 'ends_at' => null],
        ['title' => 'Ended', 'image_path' => 'b/ended.webp', 'is_active' => true, 'starts_at' => null, 'ends_at' => $now->copy()->subDay()],
        ['title' => 'Scheduled', 'image_path' => 'b/later.webp', 'is_active' => true, 'starts_at' => $now->copy()->addDay(), 'ends_at' => null],
    ]);
    DB::table('cms_pages')->insert([
        ['slug' => 'about', 'title' => 'About', 'body' => 'Published', 'is_published' => true],
        ['slug' => 'draft', 'title' => 'Draft', 'body' => 'Not yet', 'is_published' => false],
    ]);
    DB::table('faqs')->insert([
        ['question' => 'Shown?', 'answer' => 'Yes', 'is_published' => true],
        ['question' => 'Hidden?', 'answer' => 'Yes', 'is_published' => false],
    ]);
    DB::table('announcements')->insert([
        ['title' => 'For buyers', 'audience' => 'storefront', 'is_active' => true],
        ['title' => 'For everyone', 'audience' => 'all', 'is_active' => true],
        ['title' => 'For suppliers', 'audience' => 'vendors', 'is_active' => true],
        ['title' => 'Switched off', 'audience' => 'all', 'is_active' => false],
    ]);
});

it('sees only live site content', function () {
    $catalog = DB::connection('catalog');

    expect($catalog->table('categories')->pluck('slug')->all())->toBe(['bags'])
        ->and($catalog->table('banners')->pluck('title')->all())->toBe(['Live'])
        ->and($catalog->table('cms_pages')->pluck('slug')->all())->toBe(['about'])
        ->and($catalog->table('faqs')->pluck('question')->all())->toBe(['Shown?'])
        ->and($catalog->table('announcements')->orderBy('title')->pluck('title')->all())->toBe(['For buyers', 'For everyone']);

    // The application role (admin panel) still sees every row.
    expect(DB::table('categories')->count())->toBe(2)
        ->and(DB::table('banners')->count())->toBe(4);
});

it('reads the same rows through the catalog models', function () {
    expect(CatalogCategory::query()->pluck('slug')->all())->toBe(['bags'])
        ->and(CatalogBanner::query()->pluck('title')->all())->toBe(['Live']);
});

it('lists only active categories on the home page', function () {
    $this->get('/')->assertOk()->assertSee('Bags')->assertDontSee('Retired');
});

// These assertions describe PostgreSQL-specific infrastructure: row-level security policies, the mp_catalog
// role, pg_catalog introspection and the server's own settings. MySQL has none of them, so this suite is
// skipped there; tests/Feature/Security/TenantIsolationTest.php covers the same boundaries on MySQL.
beforeEach(function (): void {
    if (! Dialect::isPgsql()) {
        $this->markTestSkipped('PostgreSQL-only: row-level security and the catalog role do not exist on MySQL.');
    }
});

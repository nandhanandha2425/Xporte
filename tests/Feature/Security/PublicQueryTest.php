<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

/*
 * PV-02: what public pages read. Page content comes only from the catalog connection and its public tables; the
 * application connection does nothing for a guest except set the database context and read the public settings groups
 * (site name, contact details, price display), and for a signed-in customer reads at most their own account and
 * wishlist. No query names a private column.
 */

uses(RefreshDatabase::class);

/** Settings groups the website may read: the marketplace name and contact details, and how catalog prices show. */
const PUBLIC_SETTINGS_GROUPS = ['general', 'catalog'];

const PUBLIC_TABLES = ['announcements', 'banners', 'catalog_product_offerings', 'catalog_products', 'catalog_vendors', 'categories', 'cms_pages', 'faqs'];

/** Columns marked (P) or (I) in docs/plan.md §4, plus the customer's quotation contact snapshot. */
const PRIVATE_COLUMNS = [
    'vendor_price_min', 'vendor_price_max', 'sample_vendor_price', 'vendor_unit_price', 'vendor_extra_charge', 'vendor_unit_cost',
    'vendor_cost', 'markup_percent', 'markup_fixed', 'margin', 'total_vendor_cost', 'warehouse_label', 'target_budget',
    'owner_name', 'business_email', 'mobile', 'whatsapp', 'address_line1', 'address_line2', 'gstin', 'contact_email', 'contact_phone',
    'contact_name', 'internal_review_notes', 'app_authentication_secret', 'password',
];

/** @return list<string> tables a SQL statement reads or writes */
function tablesIn(string $sql): array
{
    preg_match_all('/\b(?:from|join|into|update)\s+"?([a-z_][a-z0-9_]*)"?/i', $sql, $matches);

    return array_values(array_unique($matches[1]));
}

it('serves public pages from the public catalog tables only', function (bool $signedIn) {
    $customer = $signedIn ? User::factory()->create()->fresh() : null;
    if ($customer !== null) {
        $this->actingAs($customer);
    }

    $app = DB::connection();
    $catalog = DB::connection('catalog');
    $app->flushQueryLog();
    $app->enableQueryLog();
    $catalog->enableQueryLog();

    $catalogPages = [
        '/',
        '/products',
        '/products?q=tote&category=packaging&offering=ready_to_ship&max_moq=500&verified=1&origin=IN&min_price=1&max_price=9999&sort=price_asc',
        '/products?sort=moq',
        '/categories',
        '/custom-manufacturing',
        '/ready-to-ship?verified=1&sort=newest',
        '/request-quote',
        '/become-a-supplier',
        '/about',
        '/terms',
        '/privacy',
        '/faqs',
        '/contact',
        '/sitemap.xml',
        '/robots.txt',
        '/api/v1/categories',
        '/api/v1/products?q=tote&offering=pre_order&max_moq=100&sort=price_desc',
        '/api/v1/search/suggest?q=to&category=packaging',
    ];
    $pages = $signedIn
        ? [...$catalogPages, '/wishlist']
        : [...$catalogPages, '/login', '/register', '/forgot-password', '/reset-password/sample-token'];
    foreach ($pages as $page) {
        $this->get($page)->assertOk();
    }

    $catalogQueries = array_column($catalog->getQueryLog(), 'query');
    $appLog = $app->getQueryLog();
    $appQueries = array_column($appLog, 'query');

    expect($catalogQueries)->not->toBeEmpty()
        ->and($appQueries)->not->toBeEmpty(); // the context statements, so the log is known to be working
    foreach ($catalogQueries as $sql) {
        expect(tablesIn($sql))->each->toBeIn(PUBLIC_TABLES);
        expect($sql)->not->toMatch('/select\s+\*/i');
    }

    // The application connection only sets the database context, reads the public settings groups and, signed in,
    // may load the customer's own row and saved products (both limited to them by row-level security).
    foreach ($appLog as ['query' => $sql, 'bindings' => $bindings]) {
        $tables = tablesIn($sql);
        expect($tables)->each->toBeIn($signedIn ? ['settings', 'users', 'wishlists'] : ['settings']);
        if (in_array('settings', $tables, true)) {
            expect($bindings)->not->toBeEmpty()->each->toBeIn(PUBLIC_SETTINGS_GROUPS);
        }
    }

    foreach ([...$catalogQueries, ...$appQueries] as $sql) {
        foreach (PRIVATE_COLUMNS as $column) {
            expect(preg_match('/\b'.preg_quote($column, '/').'\b/', $sql))->toBe(0, "{$column} in: {$sql}");
        }
    }
})->with(['guest' => [false], 'customer' => [true]]);

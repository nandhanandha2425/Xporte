<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

/*
 * PV-02: what public pages read. Page content comes only from the catalog connection and its public tables; the
 * application connection does nothing for a guest except set the database context, and for a signed-in customer
 * reads at most their own account. No query names a private column.
 */

uses(RefreshDatabase::class);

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

    $pages = $signedIn ? ['/'] : ['/', '/login', '/register', '/forgot-password', '/reset-password/sample-token'];
    foreach ($pages as $page) {
        $this->get($page)->assertOk();
    }

    $catalogQueries = array_column($catalog->getQueryLog(), 'query');
    $appQueries = array_column($app->getQueryLog(), 'query');

    expect($catalogQueries)->not->toBeEmpty()
        ->and($appQueries)->not->toBeEmpty(); // the context statements, so the log is known to be working
    foreach ($catalogQueries as $sql) {
        expect(tablesIn($sql))->each->toBeIn(PUBLIC_TABLES);
        expect($sql)->not->toMatch('/select\s+\*/i');
    }

    // The application connection only sets the database context (and, signed in, may load the customer's own row).
    foreach ($appQueries as $sql) {
        expect(tablesIn($sql))->each->toBeIn($signedIn ? ['users'] : []);
    }

    foreach ([...$catalogQueries, ...$appQueries] as $sql) {
        foreach (PRIVATE_COLUMNS as $column) {
            expect(preg_match('/\b'.preg_quote($column, '/').'\b/', $sql))->toBe(0, "{$column} in: {$sql}");
        }
    }
})->with(['guest' => [false], 'customer' => [true]]);

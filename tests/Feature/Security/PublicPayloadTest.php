<?php

use App\Models\Catalog\CatalogProduct;
use App\Models\Catalog\CatalogVendor;
use App\Models\User;
use App\Support\Database\Dialect;
use Database\Seeders\DemoCatalogSeeder;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\ExpectationFailedException;
use Tests\Concerns\RefreshDatabaseWithCatalog;

/*
 * PV-03 (docs/plan.md §12): every public JSON endpoint and every storefront Livewire payload has exactly the fields on
 * its list. A field added to a resource or component without updating the list fails here, so nothing reaches the
 * browser by accident.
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

const PAYLOAD_LINK = ['slug' => null, 'name' => null, 'url' => null];

/** The shape of a product in API listings. Null marks a scalar (or null) value, ['*' => …] a list. */
function productSummaryShape(): array
{
    return [
        'slug' => null, 'name' => null, 'url' => null, 'short_description' => null,
        'image' => ['url' => null, 'alt' => null, 'width' => null, 'height' => null],
        'unit' => null, 'offering_types' => ['*' => null],
        'price' => ['min' => null, 'max' => null, 'currency' => null, 'includes_gst' => null],
        'min_order_quantity' => null, 'min_lead_time_days' => null, 'sample_available' => null, 'customization_available' => null,
        'in_stock' => null, 'is_featured' => null,
        'supplier' => ['slug' => null, 'name' => null, 'is_verified' => null, 'url' => null],
        'category' => PAYLOAD_LINK,
    ];
}

/** Fails unless $value has exactly the keys of $shape, recursively. Null values stand in for any nested shape. */
function expectShape(mixed $value, ?array $shape, string $path = 'response'): void
{
    if ($shape === null || $value === null) {
        expect(is_array($value) && $shape === null ? 'array' : 'ok')->toBe('ok', "{$path} should be a plain value");

        return;
    }

    expect($value)->toBeArray("{$path} should be an object or a list");
    if (array_key_exists('*', $shape)) {
        expect(array_is_list($value))->toBeTrue("{$path} should be a list");
        foreach ($value as $index => $item) {
            expectShape($item, $shape['*'], "{$path}[{$index}]");
        }

        return;
    }

    $keys = array_keys($value);
    sort($keys);
    $allowed = array_keys($shape);
    sort($allowed);
    expect($keys)->toBe($allowed, "{$path} has unexpected or missing fields");
    foreach ($shape as $key => $nested) {
        expectShape($value[$key], $nested, "{$path}.{$key}");
    }
}

beforeEach(function () {
    Storage::fake('local');
    Storage::fake('quarantine');
    Storage::fake('public');
    $this->seed(DemoCatalogSeeder::class);
});

it('detects a field that is not on the list', function () {
    expect(fn () => expectShape(['data' => ['slug' => 'a', 'vendor_price' => '1.00']], ['data' => ['slug' => null]]))
        ->toThrow(ExpectationFailedException::class)
        ->and(fn () => expectShape(['data' => [['slug' => 'a', 'phone' => '1']]], ['data' => ['*' => ['slug' => null]]]))
        ->toThrow(ExpectationFailedException::class)
        ->and(fn () => expectShape(['data' => ['slug' => ['nested' => 'x']]], ['data' => ['slug' => null]]))
        ->toThrow(ExpectationFailedException::class);
});

it('returns only the listed fields from every API endpoint', function () {
    $category = ['slug' => null, 'name' => null, 'description' => null, 'url' => null];
    expectShape($this->getJson('/api/v1/categories')->assertOk()->json(), ['data' => ['*' => [...$category, 'children' => ['*' => $category]]]]);

    $paginated = [
        'data' => ['*' => productSummaryShape()],
        'links' => ['first' => null, 'last' => null, 'prev' => null, 'next' => null],
        'meta' => [
            'current_page' => null, 'from' => null, 'last_page' => null, 'path' => null, 'per_page' => null, 'to' => null, 'total' => null,
            'links' => ['*' => ['url' => null, 'label' => null, 'page' => null, 'active' => null]],
        ],
    ];
    $listing = $this->getJson('/api/v1/products?per_page=2')->assertOk()->assertJsonPath('meta.total', 4)->assertJsonCount(2, 'data');
    expectShape($listing->json(), $paginated);

    $offering = [
        'type' => null, 'type_label' => null, 'price_min' => null, 'price_max' => null,
        'price_tiers' => ['*' => ['min_qty' => null, 'max_qty' => null, 'unit_price' => null]],
        'moq' => null, 'lead_time_min_days' => null, 'lead_time_max_days' => null, 'sample_available' => null, 'sample_price' => null,
        'customization_moq' => null, 'customizations' => ['*' => ['kind' => null, 'description' => null, 'extra_charge' => null]],
        'available_from' => null, 'estimated_delivery_date' => null, 'production_specs' => null, 'package_quantity' => null,
        'stock_status' => null, 'available_quantity' => null, 'remaining_capacity' => null, 'monthly_capacity' => null,
    ];
    $product = [
        ...productSummaryShape(),
        'description_html' => null, 'country_of_origin' => null, 'packaging_details' => null,
        'certifications' => ['*' => null], 'tags' => ['*' => null],
        'specifications' => ['*' => ['label' => null, 'value' => null]],
        'variants' => ['*' => ['label' => null, 'options' => ['*' => null]]],
        'images' => ['*' => ['url' => null, 'alt' => null, 'width' => null, 'height' => null]],
        'youtube_video_id' => null, 'published_at' => null,
        'offerings' => ['*' => $offering],
    ];
    foreach (CatalogProduct::query()->pluck('slug') as $slug) {
        expectShape($this->getJson("/api/v1/products/{$slug}")->assertOk()->json(), ['data' => $product]);
    }

    $supplier = [
        'slug' => null, 'name' => null, 'url' => null, 'logo_url' => null, 'description' => null, 'youtube_video_id' => null,
        'is_verified' => null, 'business_type' => null, 'business_type_label' => null, 'year_established' => null,
        'years_in_business' => null, 'product_count' => null, 'categories' => ['*' => PAYLOAD_LINK],
    ];
    foreach (CatalogVendor::query()->pluck('slug') as $slug) {
        expectShape($this->getJson("/api/v1/suppliers/{$slug}")->assertOk()->json(), ['data' => $supplier]);
    }

    $suggestions = $this->getJson('/api/v1/search/suggest?q=b')->assertOk(); // too short: empty lists
    expectShape($suggestions->json(), ['data' => ['products' => ['*' => null], 'categories' => ['*' => null], 'suppliers' => ['*' => null]]]);
    expect($suggestions->json('data.products'))->toBe([]);
    foreach (['bag', 'bottle', 'pack', 'co'] as $term) {
        expectShape($this->getJson("/api/v1/search/suggest?q={$term}")->assertOk()->json(), ['data' => [
            'products' => ['*' => [...PAYLOAD_LINK, 'image_url' => null]],
            'categories' => ['*' => PAYLOAD_LINK],
            'suppliers' => ['*' => [...PAYLOAD_LINK, 'is_verified' => null]],
        ]]);
    }

    $this->getJson('/api/v1/products/not-a-product')->assertNotFound()->assertJsonStructure(['message']);
});

it('keeps storefront Livewire payloads to the listed form fields', function () {
    $payload = function (string $html): array {
        expect(preg_match_all('/wire:snapshot="([^"]+)"/', $html, $matches))->toBeGreaterThan(0);

        return array_merge(...array_map(function (string $snapshot): array {
            $data = json_decode(html_entity_decode($snapshot, ENT_QUOTES | ENT_HTML5), true, flags: JSON_THROW_ON_ERROR)['data'];
            $keys = array_keys($data);
            sort($keys);

            return $keys;
        }, $matches[1]));
    };

    expect($payload((string) $this->get('/login')->getContent()))->toBe(['email', 'password', 'remember'])
        ->and($payload((string) $this->get('/register')->getContent()))->toBe(['company_name', 'email', 'name', 'password', 'password_confirmation', 'phone', 'terms'])
        ->and($payload((string) $this->get('/forgot-password')->getContent()))->toBe(['email', 'status'])
        ->and($payload((string) $this->get('/reset-password/sample-token?email=buyer%40example.test')->getContent()))->toBe(['email', 'password', 'password_confirmation', 'token']);

    $this->actingAs(User::factory()->unverified()->create()->fresh());
    expect($payload((string) $this->get('/verify-email')->getContent()))->toBe(['code', 'notice', 'resendIn']);

    $this->actingAs(User::factory()->create()->fresh());
    expect($payload((string) $this->get('/account')->getContent()))->toBe([
        'address_line1', 'address_line2', 'city', 'company_name', 'current_password', 'gstin', 'name', 'password',
        'password_confirmation', 'phone', 'pincode', 'state_code',
    ]);
});

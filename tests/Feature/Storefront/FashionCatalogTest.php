<?php

use App\Models\Catalog\CatalogCategory;
use App\Models\Catalog\CatalogProduct;
use App\Models\Category;
use App\Settings\CatalogSettings;
use Database\Seeders\DemoCatalogSeeder;
use Database\Seeders\FashionCatalogSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\RefreshDatabaseWithCatalog;

/*
 * The fashion catalog and its buyer filters: the five main categories with subcategories, filters set per category
 * (material, fit, season…) and applied from specifications, certification filters, and the same results on the
 * website and in the API.
 */

uses(RefreshDatabaseWithCatalog::class);

const F_BIKER = 'Lambskin leather biker jacket';
const F_TRENCH = 'Double-breasted leather trench coat';
const F_SWEATER = 'Merino wool crew-neck sweater';
const F_CARDIGAN = 'Cable-knit cotton cardigan';
const F_PUFFER = 'Lightweight down puffer jacket';
const F_PARKA = 'Waterproof hooded rain parka';
const F_SHIRT = 'Linen camp-collar shirt';
const F_DRESS = 'Hand block-print cotton dress';
const F_ROMPER = 'Organic cotton baby romper';
const F_HANDBAG = 'Structured leather top-handle handbag';
const F_BACKPACK = 'Waxed canvas everyday backpack';
const F_ALL = [F_BIKER, F_TRENCH, F_SWEATER, F_CARDIGAN, F_PUFFER, F_PARKA, F_SHIRT, F_DRESS, F_ROMPER, F_HANDBAG, F_BACKPACK];

// Settings rows survive the table truncation, so the display-currency rates the seeder writes would reach later tests.
afterEach(function (): void {
    $settings = app(CatalogSettings::class);
    $settings->display_rates = [];
    $settings->save();
});

beforeEach(function () {
    Storage::fake('local');
    Storage::fake('quarantine');
    Storage::fake('public');
});

/** Fails unless the page shows exactly these products. */
function expectFashion(string $html, array $shown, string $page): void
{
    foreach (F_ALL as $name) {
        expect(str_contains($html, e($name)))->toBe(in_array($name, $shown, true), "{$name} on {$page}");
    }
}

it('has the five main categories with subcategories and publishes the fashion products', function () {
    $this->seed(FashionCatalogSeeder::class);

    $tree = CatalogCategory::query()->orderBy('sort_order')->orderBy('name')->get(CatalogCategory::COLUMNS);
    $roots = $tree->whereNull('parent_id');
    expect($roots->pluck('name')->all())->toBe(['Leather Garments', 'Knitwear', 'Outerwear', 'Apparel', 'Bags & Accessories']);
    expect($tree->where('parent_id', $roots->firstWhere('name', 'Apparel')->id)->pluck('name')->all())->toBe(["Men's Wear", "Women's Wear", "Kids' Wear"]);
    foreach ($roots as $root) {
        expect($tree->where('parent_id', $root->id)->count())->toBeGreaterThanOrEqual(3)
            ->and(count((array) $root->filter_attributes))->toBeGreaterThanOrEqual(4);
    }

    expect(CatalogProduct::query()->orderBy('name')->pluck('name')->all())->toEqualCanonicalizing(F_ALL);

    $this->get('/categories')->assertOk()->assertSee(['Leather Garments', 'Knitwear', 'Outerwear', 'Apparel', 'Bags &amp; Accessories', 'Kids&#039; Wear'], false);

    // The catalog copy keeps every specification and variant as a normalised attribute.
    $biker = CatalogProduct::query()->where('name', F_BIKER)->firstOrFail(['product_id', 'attributes']);
    expect($biker->attributes)->toMatchArray([
        'leather_type' => ['lambskin'], 'finish' => ['matte'], 'gender' => ['men', 'women', 'unisex'],
        'colour' => ['black', 'brown', 'tan'], 'season' => ['autumn/winter'],
    ]);
});

it('filters by each category’s own attributes on the website and in the API', function () {
    $this->seed(FashionCatalogSeeder::class);

    $cases = [
        'category=leather-garments' => [F_BIKER, F_TRENCH],
        'category=leather-garments&a_leather_type=lambskin' => [F_BIKER],
        'category=leather-garments&a_leather_type=lambskin,goatskin' => [F_BIKER, F_TRENCH],
        'category=leather-garments&a_gender=women&a_lining=cotton' => [F_TRENCH],
        'category=knitwear&a_yarn=merino+wool' => [F_SWEATER],
        'category=knitwear&a_gender=women&a_colour=navy' => [F_SWEATER, F_CARDIGAN],
        'category=knitwear&a_knit_style=cable+knit&a_gauge=5gg' => [F_CARDIGAN],
        'category=outerwear&a_insulation=down' => [F_PUFFER],
        'category=outerwear&a_water_resistance=waterproof' => [F_PARKA],
        'category=outerwear&a_season=all+season&a_colour=yellow' => [F_PARKA],
        'category=apparel&a_fabric=linen,cotton' => [F_SHIRT, F_DRESS, F_ROMPER],
        'category=apparel&a_garment_type=dresses&a_season=spring/summer' => [F_DRESS],
        'category=mens-wear&a_fit=relaxed' => [F_SHIRT],
        'category=kids-wear' => [F_ROMPER],
        'category=bags-accessories&a_material=leather' => [F_HANDBAG],
        'category=bags-accessories&a_style=backpack&a_hardware=gunmetal' => [F_BACKPACK],
        'category=womens-wear&a_fabric=denim' => [],
        // Certifications and unknown or malformed attributes.
        'cert=GOTS' => [F_CARDIGAN, F_DRESS, F_ROMPER],
        'cert=GOTS&a_season=spring/summer' => [F_DRESS],
        'a_unknown=whatever' => [],
        'a_BAD=x&a_fit[]=' => F_ALL,
    ];
    foreach ($cases as $query => $shown) {
        $names = $this->getJson("/api/v1/products?{$query}&per_page=48")->assertOk()->json('data.*.name');
        expect($names)->toEqualCanonicalizing($shown, "/api/v1/products?{$query}");
        expectFashion((string) $this->get("/products?{$query}")->assertOk()->getContent(), $shown, "/products?{$query}");
    }

    // A category page offers its own filters, with the options its admin listed, and shows what is chosen.
    $page = $this->get('/categories/outerwear?a_season=all+season&cert=OEKO-TEX+Standard+100')->assertOk()
        ->assertSee(['Shell fabric', 'Insulation', 'Water resistance', 'Recycled polyester', 'Waterproof', 'Certification', 'Season: All season', 'OEKO-TEX Standard 100'])
        ->assertDontSee(['Leather type', 'Garment type']);
    preg_match('~name="a_season\[\]" value="all season" checked~', (string) $page->getContent(), $checked);
    expect($checked)->not->toBeEmpty();
    // Subcategory pages use their parent's filters, and the chip removes just that attribute.
    $this->get('/categories/womens-wear?a_fit=regular')->assertOk()->assertSee(['Garment type', 'Fit: Regular'])
        ->assertSee('href="'.e(route('storefront.categories.show', ['slug' => 'womens-wear'])).'"', false);
    // A page with no category (all products) has no attribute filters, only the general ones.
    $this->get('/products')->assertOk()->assertDontSee(['Garment type', 'Leather type'])->assertSee('Certification');
});

it('uses a category’s filter list as soon as an admin changes it, without a rebuild', function () {
    $this->seed(FashionCatalogSeeder::class);

    $this->get('/categories/knitwear')->assertOk()->assertSee('Cashmere')->assertDontSee('Alpaca');

    $knitwear = Category::query()->where('slug', 'knitwear')->firstOrFail();
    $filters = $knitwear->filter_attributes;
    $filters[0]['options'][] = 'Alpaca';
    $knitwear->update(['filter_attributes' => $filters]);
    app()->forgetScopedInstances(); // a real request starts with a fresh category list; this test reuses one container

    $this->get('/categories/knitwear')->assertOk()->assertSee(['Cashmere', 'Alpaca']);

    // Removing every filter leaves the page with only the general ones.
    $knitwear->update(['filter_attributes' => null]);
    app()->forgetScopedInstances();
    $this->get('/categories/knitwear')->assertOk()->assertDontSee('Yarn')->assertSee(['Offering type', 'Country of origin']);
});

it('is safe to run twice, and retires the older sample catalog', function () {
    $this->seed(DemoCatalogSeeder::class);
    expect(CatalogProduct::query()->count())->toBe(4);

    $this->seed(FashionCatalogSeeder::class);
    $this->seed(FashionCatalogSeeder::class); // the second run finds its suppliers and does nothing

    expect(CatalogProduct::query()->orderBy('name')->pluck('name')->all())->toEqualCanonicalizing(F_ALL)
        ->and(DB::table('catalog_vendors')->count())->toBe(6)
        ->and(DB::table('vendors')->where('slug', 'agra-heritage-leathers')->count())->toBe(1);

    // The older categories are hidden from the public catalog, and their pages no longer exist.
    expect(DB::table('catalog_vendors')->pluck('slug')->all())->not->toContain('coastal-weaves', 'orbit-precision-components');
    expect(CatalogCategory::query()->pluck('slug')->all())->not->toContain('packaging', 'bags-textiles', 'drinkware', 'tote-bags');
    $this->get('/categories/packaging')->assertNotFound();
    $this->get('/categories')->assertOk()->assertDontSee('Industrial Supplies');

    // Every fashion supplier has an approved company video: its card plays it. A supplier with its own clip plays that
    // file on its profile; one without (Little Loom) embeds the shared YouTube stand-in.
    $suppliers = (string) $this->get('/suppliers')->assertOk()->getContent();
    expect(substr_count($suppliers, 'data-card-video="jNQXAC9IVRw"'))->toBe(6);
    $this->get('/suppliers/agra-heritage-leathers')->assertOk()->assertSee('/storage/vendors/', false)->assertSee('showroom tour', false);
    $this->get('/suppliers/little-loom-kidswear')->assertOk()->assertSee('youtube-nocookie.com/embed/jNQXAC9IVRw', false);

    // Suppliers with several products show all of them on one profile.
    $this->get('/suppliers/agra-heritage-leathers')->assertOk()->assertSee([F_BIKER, F_TRENCH, 'Leather Garments']);
});

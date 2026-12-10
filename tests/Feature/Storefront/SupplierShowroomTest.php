<?php

use App\Enums\BusinessType;
use App\Models\Category;
use App\Models\Product;
use App\Models\Vendor;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\RefreshDatabaseWithCatalog;

uses(RefreshDatabaseWithCatalog::class);

it('finds suppliers by their public listings and combines showroom filters', function (): void {
    $leather = Category::factory()->create(['name' => 'Leather goods', 'slug' => 'leather-goods']);
    $apparel = Category::factory()->create(['name' => 'Apparel', 'slug' => 'apparel']);

    foreach ([
        ['North Workshop', 'north-workshop', $leather, 'IN', true, BusinessType::Manufacturer, 'FG90% leather tote'],
        ['West Workshop', 'west-workshop', $leather, 'GB', true, BusinessType::Manufacturer, 'FG901 leather tote'],
        ['East Trading', 'east-trading', $leather, 'IN', false, BusinessType::Trader, 'FG902 leather tote'],
        ['South Studio', 'south-studio', $apparel, 'IN', true, BusinessType::Manufacturer, 'FG903 cotton tote'],
    ] as [$name, $slug, $category, $country, $verified, $businessType, $productName]) {
        $vendor = Vendor::factory()->create(['company_name' => $name, 'slug' => $slug]);
        $product = Product::factory()->for($vendor)->create();
        DB::table('catalog_vendors')->insert([
            'vendor_id' => $vendor->id, 'slug' => $slug, 'display_name' => $name,
            'country_code' => $country, 'is_verified' => $verified,
            'business_type' => $businessType->value, 'product_count' => 1,
        ]);
        DB::table('catalog_products')->insert([
            'product_id' => $product->id, 'vendor_id' => $vendor->id, 'slug' => $product->slug,
            'name' => $productName, 'category_id' => $category->id, 'unit' => 'piece', 'country_of_origin' => $country,
            'certifications' => json_encode($slug === 'south-studio' ? ['OEKO-TEX'] : ['GOTS'], JSON_THROW_ON_ERROR),
        ]);
    }

    $this->get('/suppliers?q='.rawurlencode('fg90%'))
        ->assertOk()->assertSee('North Workshop')->assertDontSee('West Workshop')
        ->assertSee('name="q" type="search" value="fg90%"', false);

    $this->get('/suppliers?type=manufacturer&category=leather-goods&country=IN&certification=GOTS&verified=1')
        ->assertOk()->assertSee('1 supplier')->assertSee('North Workshop')
        ->assertDontSee(['West Workshop', 'East Trading', 'South Studio'])
        ->assertSee('value="GOTS" selected', false)
        ->assertSee('name="verified" value="1" checked', false);

    $this->get('/suppliers?q=workshop')->assertOk()->assertSee(['North Workshop', 'West Workshop'])
        ->assertSee('href="'.route('storefront.products.index', ['q' => 'workshop']).'"', false);

    $this->get('/suppliers/north-workshop')->assertOk()
        ->assertSee(['Virtual showroom', 'Listed product certifications', 'GOTS'])
        ->assertSee('href="'.route('home', ['supplier' => 'north-workshop']).'#inquiry"', false);
});

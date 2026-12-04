<?php

use App\Domain\Pricing\MarkupResolver;
use App\Domain\Pricing\PriceCalculator;
use App\Enums\MarkupScope;
use App\Enums\OfferingType;
use App\Models\Category;
use App\Models\MarkupRule;
use App\Models\ProductOffering;
use App\Models\ProductRevision;
use App\Settings\CatalogSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('takes the most specific active rule for the offering and effective time', function () {
    $category = Category::factory()->create();
    $revision = ProductRevision::factory()->create(['category_id' => $category->id]);
    $type = OfferingType::ReadyToShip;
    $scopes = [
        [MarkupScope::Global, []],
        [MarkupScope::Category, ['category_id' => $category->id]],
        [MarkupScope::Vendor, ['vendor_id' => $revision->vendor_id]],
        [MarkupScope::Product, ['product_id' => $revision->product_id]],
    ];
    $resolve = fn () => app(MarkupResolver::class)->resolve($type, $revision->product_id, $revision->vendor_id, $category->id);

    expect($resolve())->toBeNull();

    foreach ($scopes as [$scope, $target]) {
        $rule = MarkupRule::query()->create([...$target, 'scope' => $scope]);
        expect($resolve()?->id)->toBe($rule->id);
        $typed = MarkupRule::query()->create([...$target, 'scope' => $scope, 'offering_type' => $type]);
        expect($resolve()?->id)->toBe($typed->id);
    }

    $target = ['scope' => MarkupScope::Product, 'product_id' => $revision->product_id];
    MarkupRule::query()->create([...$target, 'offering_type' => OfferingType::WhiteLabeling]);
    MarkupRule::query()->create([...$target, 'offering_type' => $type, 'is_active' => false]);
    MarkupRule::query()->create([...$target, 'offering_type' => $type, 'ends_at' => now()->subDay()]);
    $scheduled = MarkupRule::query()->create([...$target, 'offering_type' => $type, 'starts_at' => now()->addDay()]);

    expect($resolve()?->id)->toBe($typed->id);
    $this->travel(2)->days();
    expect($resolve()?->id)->toBe($scheduled->id);
});

it('computes markup, rounds half up and exposes only customer amounts for tiers', function () {
    app(CatalogSettings::class)->price_rounding_increment = '1.00';
    $offering = ProductOffering::factory()->create([
        'vendor_price_min' => '100.00',
        'vendor_price_max' => '150.00',
        'sample_available' => true,
        'sample_vendor_price' => '25.00',
    ]);
    $offering->priceTiers()->create([
        'vendor_id' => $offering->vendor_id, 'min_qty' => 100, 'max_qty' => null, 'vendor_unit_price' => '87.50',
    ]);
    MarkupRule::query()->create([
        'scope' => MarkupScope::Global, 'percent' => '10.00', 'fixed_amount' => '2.50',
    ]);

    $calculator = app(PriceCalculator::class);
    expect($calculator->forOffering($offering))->toBe([
        'price_min' => '113.00',
        'price_max' => '168.00',
        'sample_price' => '30.00',
        'price_tiers' => [['min_qty' => 100, 'max_qty' => null, 'unit_price' => '99.00']],
    ])->and($calculator->unitPrice(null, '10', '2.50'))->toBeNull();

    app(CatalogSettings::class)->price_rounding_increment = '0.05';
    expect($calculator->unitPrice('1.02', '0', '0.01'))->toBe('1.05');
});

<?php

use App\Domain\Catalog\FilterAttributes;
use App\Domain\Catalog\ProductFilters;
use App\Models\Catalog\CatalogCategory;
use Illuminate\Support\Collection;

/* Fashion filters (docs: category filters): how specifications become filterable attributes, and how the URL is read. */

it('turns names and values into stable keys', function () {
    expect(FilterAttributes::key('Fabric weight'))->toBe('fabric_weight')
        ->and(FilterAttributes::key('  Leather type '))->toBe('leather_type')
        ->and(FilterAttributes::key('Gender / age'))->toBe('gender_age')
        ->and(FilterAttributes::key('!!!'))->toBe('')
        ->and(strlen(FilterAttributes::key(str_repeat('a', 100))))->toBe(40);

    expect(FilterAttributes::values('Cotton, Linen; SILK|cotton'))->toBe(['cotton', 'linen', 'silk'])
        ->and(FilterAttributes::values('Spring/Summer'))->toBe(['spring/summer'])
        ->and(FilterAttributes::values(" , ;\x00 "))->toBe([])
        ->and(FilterAttributes::values(str_repeat('x', 61)))->toBe([])
        ->and(count(FilterAttributes::values(implode(',', range(1, 40)))))->toBe(10);
});

it('collects every specification and variant of a product as attributes', function () {
    $attributes = FilterAttributes::extract(
        [['label' => 'Material', 'value' => 'Cotton, Linen'], ['label' => 'Fit', 'value' => 'Relaxed'], ['label' => '???', 'value' => 'ignored']],
        [['label' => 'Colour', 'options' => ['Navy', 'Black']], ['label' => 'material', 'options' => ['Silk']]],
    );

    expect($attributes)->toBe([
        'material' => ['cotton', 'linen', 'silk'],
        'fit' => ['relaxed'],
        'colour' => ['navy', 'black'],
    ]);
});

it('offers the filters of the top-level category, also on its subcategories', function () {
    $root = (new CatalogCategory)->forceFill(['id' => 1, 'parent_id' => null, 'filter_attributes' => [
        ['label' => 'Fabric', 'options' => ['Cotton', 'Linen']],
        ['label' => 'Empty', 'options' => []],
        ['label' => '', 'options' => ['x']],
        'not-a-definition',
    ]]);
    $child = (new CatalogCategory)->forceFill(['id' => 2, 'parent_id' => 1]);
    $other = (new CatalogCategory)->forceFill(['id' => 3, 'parent_id' => null]);
    $all = new Collection([$root, $child, $other]);

    $expected = [['key' => 'fabric', 'label' => 'Fabric', 'options' => ['Cotton', 'Linen']]];
    expect(FilterAttributes::definitions($root, $all))->toBe($expected)
        ->and(FilterAttributes::definitions($child, $all))->toBe($expected)
        ->and(FilterAttributes::definitions($other, $all))->toBe([])
        ->and(FilterAttributes::definitions(null, $all))->toBe([]);
});

it('reads attribute and certification filters from the address and writes them back', function () {
    $filters = ProductFilters::fromQuery([
        'a_fabric' => 'Cotton, Linen',
        'a_fit' => ['Relaxed', ['nested'], 'Slim'],
        'a_BAD' => 'x',
        'a_' => 'x',
        'a_empty' => ' , ',
        'cert' => ' GOTS ',
        'sort' => 'newest',
    ], withPrices: true);

    expect($filters->attributes)->toBe(['fabric' => ['cotton', 'linen'], 'fit' => ['relaxed', 'slim']])
        ->and($filters->certification)->toBe('GOTS')
        ->and($filters->toQuery())->toBe(['cert' => 'GOTS', 'a_fabric' => 'cotton,linen', 'a_fit' => 'relaxed,slim', 'sort' => 'newest']);

    // The written form reads back to the same filters.
    expect(ProductFilters::fromQuery($filters->toQuery(), true)->attributes)->toBe($filters->attributes);

    // Attributes survive adding a fixed category, and the number of attributes and values is limited.
    expect($filters->with(category: 'apparel')->attributes)->toBe($filters->attributes);
    $many = [];
    foreach (range(1, 20) as $i) {
        $many["a_key{$i}"] = implode(',', range(1, 30));
    }
    $limited = ProductFilters::fromQuery($many, true);
    expect($limited->attributes)->toHaveCount(ProductFilters::MAX_ATTRIBUTES)
        ->and(count(array_values($limited->attributes)[0]))->toBe(ProductFilters::MAX_ATTRIBUTE_VALUES);
});

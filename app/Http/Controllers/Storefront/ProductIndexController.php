<?php

namespace App\Http\Controllers\Storefront;

use App\Domain\Catalog\ProductFilters;
use App\Domain\Catalog\ProductSearch;
use App\Domain\Catalog\PublicCategoryData;
use App\Domain\Catalog\PublicProductData;
use App\Enums\OfferingType;
use App\Models\Catalog\CatalogCategory;
use App\Models\Catalog\CatalogProduct;
use App\Models\Catalog\CatalogVendor;
use App\Settings\CatalogSettings;
use App\Support\Storefront\Formats;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Locale;

/**
 * The product listing (/products), each category page (/categories/{slug}) and each sourcing-type page
 * (/custom-manufacturing, /pre-order, /ready-to-ship). Category and sourcing-type pages fix one filter; customers can still
 * add the others. Filtered and searched pages are not indexed, and point search engines to the unfiltered page.
 */
final class ProductIndexController
{
    public function __invoke(Request $request, ProductSearch $search, CatalogSettings $settings): View
    {
        $showPrices = $settings->show_indicative_prices_publicly;
        $filters = ProductFilters::fromQuery($request->query(), $showPrices);
        $route = 'storefront.products.index';
        $routeParameters = [];
        $fixed = [];
        $landingCategory = null;
        $landingOffering = null;

        if ($request->routeIs('storefront.categories.show')) {
            $landingCategory = $search->category((string) $request->route('slug')) ?? abort(404);
            $filters = $filters->with(category: $landingCategory->slug);
            [$route, $routeParameters, $fixed] = ['storefront.categories.show', ['slug' => $landingCategory->slug], ['category']];
        } elseif ($request->routeIs('storefront.offerings.show')) {
            $landingOffering = OfferingType::fromSlug((string) $request->route('offering')) ?? abort(404);
            $filters = $filters->with(offering: $landingOffering);
            [$route, $routeParameters, $fixed] = ['storefront.offerings.show', ['offering' => $landingOffering->slug()], ['offering']];
        }

        // The query string of this page: the filters a customer added, without the ones the page itself fixes.
        $query = array_diff_key($filters->toQuery(), array_flip($fixed));
        $selectedCategory = $search->category($filters->category);
        $supplier = $filters->supplier === '' ? null
            : CatalogVendor::query()->where('slug', $filters->supplier)->first(['vendor_id', 'slug', 'display_name']);

        $origins = CatalogProduct::query()->select('country_of_origin')->distinct()->orderBy('country_of_origin')
            ->pluck('country_of_origin')->mapWithKeys(fn (string $code): array => [$code => $this->countryName($code)])->sort()->all();
        if ($filters->origin !== '' && ! isset($origins[$filters->origin])) {
            $origins[$filters->origin] = $this->countryName($filters->origin);
        }

        $products = $search->query($filters)->paginate(12)->appends($query)
            ->through(fn (CatalogProduct $product): PublicProductData => PublicProductData::fromModel($product, $showPrices));

        // The filters of the category being browsed (its top-level category's list), for example material or fit.
        $attributeFilters = $search->attributeFilters($landingCategory ?? $selectedCategory);
        $attributeChips = [];
        foreach ($filters->attributes as $key => $values) {
            $label = collect($attributeFilters)->firstWhere('key', $key)['label'] ?? Str::headline($key);
            $options = collect($attributeFilters)->firstWhere('key', $key)['options'] ?? [];
            // Show each value as the admin wrote the option ("Spring/Summer"), not as stored (lowercase).
            $shown = array_map(fn (string $value): string => collect($options)->first(fn (string $option): bool => mb_strtolower($option) === $value) ?? Str::ucfirst($value), $values);
            $attributeChips['a_'.$key] = $label.': '.implode(', ', $shown);
        }

        $chips = array_diff_key(array_filter([
            ...$attributeChips,
            'cert' => $filters->certification === '' ? null : $filters->certification,
            'category' => $filters->category === '' ? null : ($selectedCategory->name ?? $filters->category),
            'supplier' => $filters->supplier === '' ? null : ($supplier->display_name ?? $filters->supplier),
            'offering' => $filters->offering?->getLabel(),
            'origin' => $origins[$filters->origin] ?? null,
            'verified' => $filters->verified ? 'Verified suppliers' : null,
            'max_moq' => $filters->maxMoq > 0 ? 'Order up to '.Formats::number($filters->maxMoq) : null,
            'min_price' => $filters->minPrice !== '' ? 'From '.Formats::money($filters->minPrice) : null,
            'max_price' => $filters->maxPrice !== '' ? 'Up to '.Formats::money($filters->maxPrice) : null,
        ]), array_flip($fixed));

        $parent = $landingCategory?->parent_id === null ? null
            : $search->categories()->firstWhere('id', $landingCategory->parent_id);
        $breadcrumbs = match (true) {
            $landingCategory !== null => [
                ['Home', route('home')],
                ['Categories', route('storefront.categories.index')],
                ...($parent instanceof CatalogCategory ? [[$parent->name, route('storefront.categories.show', ['slug' => $parent->slug])]] : []),
                [$landingCategory->name, null],
            ],
            $landingOffering !== null => [['Home', route('home')], ['Products', route('storefront.products.index')], [$landingOffering->getLabel(), null]],
            default => [['Home', route('home')], ['Products', null]],
        };

        $sortOptions = ['recommended' => 'Recommended', 'newest' => 'Newest', 'moq' => 'Minimum order'];
        if ($showPrices) {
            $sortOptions += ['price_asc' => 'Price: low to high', 'price_desc' => 'Price: high to low'];
        }

        return view('storefront.products.index', [
            'products' => $products,
            'heading' => match (true) {
                $filters->search !== '' => 'Results for “'.$filters->search.'”',
                $landingCategory !== null => $landingCategory->name,
                $landingOffering !== null => $landingOffering->getLabel(),
                $selectedCategory !== null => $selectedCategory->name,
                default => 'Browse products',
            },
            'landingCategory' => $landingCategory === null ? null : PublicCategoryData::fromModel($landingCategory),
            'landingOffering' => $landingOffering,
            'subcategories' => $landingCategory === null ? [] : array_map(
                fn (CatalogCategory $child): PublicCategoryData => PublicCategoryData::fromModel($child),
                array_values($search->categories()->where('parent_id', $landingCategory->id)->all()),
            ),
            'breadcrumbs' => $breadcrumbs,
            'pageUrl' => fn (array $parameters = []): string => route($route, $routeParameters + $parameters),
            'fixed' => $fixed,
            'categories' => array_map(fn (array $group): array => [
                'category' => PublicCategoryData::fromModel($group['category']),
                'children' => array_map(fn (CatalogCategory $child): PublicCategoryData => PublicCategoryData::fromModel($child), $group['children']),
            ], $search->categoryTree()),
            'offeringTypes' => OfferingType::cases(),
            'origins' => $origins,
            'attributeFilters' => $attributeFilters,
            'certifications' => $search->certifications(),
            'filters' => $query,
            'appliedFilters' => $filters->toQuery(),
            'chips' => $chips,
            'sortOptions' => $sortOptions,
            'showPrices' => $showPrices,
            'invalidPriceRange' => $filters->invalidPriceRange(),
            'indexable' => $query === [],
        ]);
    }

    private function countryName(string $code): string
    {
        return Locale::getDisplayRegion('und_'.$code, 'en') ?: $code;
    }
}

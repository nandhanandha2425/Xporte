<?php

namespace App\Http\Controllers\Storefront;

use App\Domain\Catalog\ProductFilters;
use App\Domain\Catalog\ProductSearch;
use App\Domain\Catalog\PublicCategoryData;
use App\Domain\Catalog\PublicProductData;
use App\Domain\Catalog\PublicVendorData;
use App\Models\Catalog\CatalogCategory;
use App\Models\Catalog\CatalogProduct;
use App\Models\Catalog\CatalogVendor;
use App\Settings\CatalogSettings;
use Illuminate\Contracts\View\View;

/**
 * A supplier's public profile (/suppliers/{slug}): name, logo, description, approved video, badge, business type,
 * years in business, categories and published products (docs/plan.md v2.1 #9). Read from the public catalog copy,
 * which has no contact details to show.
 */
final class SupplierShowController
{
    public function __invoke(string $slug, ProductSearch $search, CatalogSettings $settings): View
    {
        $row = CatalogVendor::query()->where('slug', $slug)->firstOrFail(CatalogVendor::COLUMNS);
        $supplier = PublicVendorData::fromModel($row);
        $showPrices = $settings->show_indicative_prices_publicly;

        $categoryIds = array_map('intval', array_filter((array) $row->category_ids, 'is_numeric'));
        $categories = array_values($search->categories()
            ->filter(fn (CatalogCategory $category): bool => in_array($category->id, $categoryIds, true))
            ->map(fn (CatalogCategory $category): PublicCategoryData => PublicCategoryData::fromModel($category))
            ->all());

        $products = $search->query(new ProductFilters(supplier: $row->slug))->paginate(12)
            ->through(fn (CatalogProduct $product): PublicProductData => PublicProductData::fromModel($product, $showPrices));

        $canonical = route('storefront.suppliers.show', ['slug' => $supplier->slug]);

        return view('storefront.suppliers.show', [
            'supplier' => $supplier,
            'categories' => $categories,
            'products' => $products,
            'showPrices' => $showPrices,
            'canonical' => $products->currentPage() > 1 ? $canonical.'?page='.$products->currentPage() : $canonical,
            'structuredData' => array_filter([
                '@context' => 'https://schema.org',
                '@type' => 'Organization',
                'name' => $supplier->name,
                'url' => $canonical,
                'logo' => $supplier->logoUrl === null ? null : url($supplier->logoUrl),
                'description' => $supplier->description,
                'foundingDate' => $supplier->yearEstablished === null ? null : (string) $supplier->yearEstablished,
            ], fn (mixed $value): bool => $value !== null),
        ]);
    }
}

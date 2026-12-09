<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Catalog\ProductFilters;
use App\Domain\Catalog\ProductSearch;
use App\Domain\Catalog\PublicProductData;
use App\Http\Resources\Api\V1\ProductResource;
use App\Http\Resources\Api\V1\ProductSummaryResource;
use App\Models\Catalog\CatalogProduct;
use App\Settings\CatalogSettings;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * GET /api/v1/products and /api/v1/products/{slug}. Listings take the same filters as the website (q, category,
 * supplier, offering, origin, verified, max_moq, min_price, max_price, sort), checked by ProductFilters, plus
 * per_page (1–48, default 24).
 */
final class ProductController
{
    public function index(Request $request, ProductSearch $search, CatalogSettings $settings): AnonymousResourceCollection
    {
        $showPrices = $settings->show_indicative_prices_publicly;
        $filters = ProductFilters::fromQuery($request->query(), $showPrices);
        $perPage = $request->query('per_page');
        $perPage = is_string($perPage) && preg_match('/^\d{1,2}$/D', $perPage) === 1 ? max(1, min(48, (int) $perPage)) : 24;

        $products = $search->query($filters)
            ->paginate($perPage)
            ->appends([...$filters->toQuery(), ...($perPage !== 24 ? ['per_page' => $perPage] : [])])
            ->through(fn (CatalogProduct $product): PublicProductData => PublicProductData::fromModel($product, $showPrices));

        return ProductSummaryResource::collection($products);
    }

    public function show(string $slug, CatalogSettings $settings): ProductResource
    {
        $product = CatalogProduct::query()->forPublicPages(withOfferings: true)->where('slug', $slug)->firstOrFail();

        return new ProductResource(PublicProductData::fromModel($product, $settings->show_indicative_prices_publicly));
    }
}

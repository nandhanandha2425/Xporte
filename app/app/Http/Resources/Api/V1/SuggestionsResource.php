<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Catalog\CatalogCategory;
use App\Models\Catalog\CatalogProduct;
use App\Models\Catalog\CatalogVendor;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Search suggestions (docs/plan.md §9.3): names and links only. Every field is listed here; PV-03 fails on any other.
 *
 * @property-read array{products: list<CatalogProduct>, categories: list<CatalogCategory>, suppliers: list<CatalogVendor>} $resource
 */
final class SuggestionsResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'products' => array_map(function (CatalogProduct $product): array {
                $image = ((array) $product->images)[0] ?? null;

                return [
                    'slug' => $product->slug,
                    'name' => $product->name,
                    'url' => route('storefront.products.show', ['slug' => $product->slug]),
                    'image_url' => is_array($image) && is_string($image['url'] ?? null) ? url($image['url']) : null,
                ];
            }, $this->resource['products']),
            'categories' => array_map(fn (CatalogCategory $category): array => [
                'slug' => $category->slug,
                'name' => $category->name,
                'url' => route('storefront.categories.show', ['slug' => $category->slug]),
            ], $this->resource['categories']),
            'suppliers' => array_map(fn (CatalogVendor $supplier): array => [
                'slug' => $supplier->slug,
                'name' => $supplier->display_name,
                'is_verified' => (bool) $supplier->is_verified,
                'url' => route('storefront.suppliers.show', ['slug' => $supplier->slug]),
            ], $this->resource['suppliers']),
        ];
    }
}

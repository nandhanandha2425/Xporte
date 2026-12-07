<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Catalog\ProductSearch;
use App\Domain\Catalog\PublicCategoryData;
use App\Domain\Catalog\PublicVendorData;
use App\Http\Resources\Api\V1\SupplierResource;
use App\Models\Catalog\CatalogCategory;
use App\Models\Catalog\CatalogVendor;

/** GET /api/v1/suppliers/{slug}: a supplier's public profile. Its products are listed by /products?supplier={slug}. */
final class SupplierController
{
    public function __invoke(string $slug, ProductSearch $search): SupplierResource
    {
        $row = CatalogVendor::query()->where('slug', $slug)->firstOrFail(CatalogVendor::COLUMNS);
        $categoryIds = array_map('intval', array_filter((array) $row->category_ids, 'is_numeric'));

        return new SupplierResource([
            'supplier' => PublicVendorData::fromModel($row),
            'categories' => array_values($search->categories()
                ->filter(fn (CatalogCategory $category): bool => in_array($category->id, $categoryIds, true))
                ->map(fn (CatalogCategory $category): PublicCategoryData => PublicCategoryData::fromModel($category))
                ->all()),
        ]);
    }
}

<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Catalog\ProductSearch;
use App\Domain\Catalog\PublicCategoryData;
use App\Http\Resources\Api\V1\CategoryResource;
use App\Models\Catalog\CatalogCategory;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** GET /api/v1/categories: every active category with its subcategories, in display order. */
final class CategoryController
{
    public function __invoke(ProductSearch $search): AnonymousResourceCollection
    {
        return CategoryResource::collection(collect($search->categoryTree())->map(
            fn (array $group): PublicCategoryData => PublicCategoryData::fromModel($group['category'])->withChildren(array_map(
                fn (CatalogCategory $child): PublicCategoryData => PublicCategoryData::fromModel($child),
                $group['children'],
            )),
        ));
    }
}

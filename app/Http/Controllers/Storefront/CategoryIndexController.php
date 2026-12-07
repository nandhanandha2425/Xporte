<?php

namespace App\Http\Controllers\Storefront;

use App\Domain\Catalog\ProductSearch;
use App\Domain\Catalog\PublicCategoryData;
use App\Models\Catalog\CatalogCategory;
use App\Models\Catalog\CatalogProduct;
use Illuminate\Contracts\View\View;

/** Product Categories (/categories): every category with its subcategories and how many products each holds. */
final class CategoryIndexController
{
    public function __invoke(ProductSearch $search): View
    {
        $parentOf = $search->categories()->pluck('parent_id', 'id')->all();
        $counts = [];
        $rows = CatalogProduct::query()->toBase()
            ->select(['category_id', 'subcategory_id'])
            ->selectRaw('count(product_id) as products')
            ->groupBy('category_id', 'subcategory_id')
            ->get();
        foreach ($rows as $row) {
            // A product counts once towards its category, its subcategory and their parents.
            $belongs = [];
            foreach ([$row->category_id, $row->subcategory_id] as $id) {
                if ($id !== null) {
                    $belongs[(int) $id] = true;
                    if (($parentOf[(int) $id] ?? null) !== null) {
                        $belongs[(int) $parentOf[(int) $id]] = true;
                    }
                }
            }
            foreach (array_keys($belongs) as $id) {
                $counts[$id] = ($counts[$id] ?? 0) + (int) $row->products;
            }
        }

        return view('storefront.categories.index', [
            'groups' => array_map(fn (array $group): array => [
                'category' => PublicCategoryData::fromModel($group['category']),
                'count' => $counts[$group['category']->id] ?? 0,
                'children' => array_map(fn (CatalogCategory $child): array => [
                    'category' => PublicCategoryData::fromModel($child),
                    'count' => $counts[$child->id] ?? 0,
                ], $group['children']),
            ], $search->categoryTree()),
        ]);
    }
}

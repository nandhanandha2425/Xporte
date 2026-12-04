<?php

namespace App\Http\Controllers\Storefront;

use App\Domain\Catalog\PublicCategoryData;
use App\Models\Catalog\CatalogCategory;
use Illuminate\Contracts\View\View;

/**
 * The home page. Phase 1 shows the active category tree only; Phase 4 builds the full page after the design
 * checkpoint. Reads through the catalog connection and renders public data objects only (docs/plan.md §5).
 */
final class HomeController
{
    private const array CATEGORY_COLUMNS = [
        'id', 'parent_id', 'slug', 'name', 'description', 'icon', 'is_featured', 'seo_title', 'seo_description',
    ];

    public function __invoke(): View
    {
        $categories = CatalogCategory::query()
            ->whereNull('parent_id')
            ->with(['children' => fn ($query) => $query->select(self::CATEGORY_COLUMNS)])
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(self::CATEGORY_COLUMNS)
            ->map(fn (CatalogCategory $category) => PublicCategoryData::fromModel($category, withChildren: true));

        return view('storefront.home', ['categories' => $categories]);
    }
}

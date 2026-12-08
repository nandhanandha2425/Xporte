<?php

namespace App\Http\Controllers\Storefront;

use App\Domain\Catalog\ProductSearch;
use App\Domain\Catalog\PublicCategoryData;
use App\Domain\Catalog\PublicProductData;
use App\Models\Catalog\CatalogBanner;
use App\Models\Catalog\CatalogCategory;
use App\Models\Catalog\CatalogProduct;
use App\Settings\CatalogSettings;
use Illuminate\Contracts\View\View;

/** Reads published home content from the catalog connection (docs/plan.md §5). */
final class HomeController
{
    public function __invoke(ProductSearch $search, CatalogSettings $settings): View
    {
        // The same category list the header menu uses, loaded once for the request.
        $categories = collect($search->categoryTree())->map(
            fn (array $group): PublicCategoryData => PublicCategoryData::fromModel($group['category'])->withChildren(array_map(
                fn (CatalogCategory $child): PublicCategoryData => PublicCategoryData::fromModel($child),
                $group['children'],
            )),
        );

        $products = CatalogProduct::query()
            ->forPublicPages()
            ->orderByDesc('is_featured')
            ->orderByDesc('published_at')
            ->orderBy('slug')
            ->limit(4)
            ->get()
            ->map(fn (CatalogProduct $product) => PublicProductData::fromModel($product, $settings->show_indicative_prices_publicly));

        return view('storefront.home', [
            'categories' => $categories,
            'products' => $products,
            'banner' => $this->homeBanner(),
        ]);
    }

    /** @return array{title: string, subtitle: ?string, image: string, mobileImage: ?string, href: ?string, label: ?string}|null */
    private function homeBanner(): ?array
    {
        $banner = CatalogBanner::query()
            ->forPublicPages()
            ->where('placement', 'home_hero')
            ->where('image_path', 'like', 'banners/%.webp')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->first(['title', 'subtitle', 'image_path', 'mobile_image_path', 'link_url', 'cta_label']);

        if ($banner === null || ! preg_match('~\Abanners/[a-z0-9-]+\.webp\z~i', $banner->image_path)) {
            return null;
        }

        return [
            'title' => $banner->title,
            'subtitle' => $banner->subtitle,
            'image' => asset('storage/'.$banner->image_path),
            'mobileImage' => $banner->mobile_image_path !== null && preg_match('~\Abanners/[a-z0-9-]+\.webp\z~i', $banner->mobile_image_path)
                ? asset('storage/'.$banner->mobile_image_path)
                : null,
            'href' => $banner->link_url !== null && preg_match('~\A/(?!/)[a-zA-Z0-9/_?&=%#.-]*\z~', $banner->link_url)
                ? $banner->link_url
                : null,
            'label' => $banner->cta_label,
        ];
    }
}

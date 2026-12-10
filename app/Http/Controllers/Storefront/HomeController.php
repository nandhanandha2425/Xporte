<?php

namespace App\Http\Controllers\Storefront;

use App\Domain\Catalog\ProductSearch;
use App\Domain\Catalog\PublicCategoryData;
use App\Domain\Catalog\PublicProductData;
use App\Domain\Catalog\PublicVendorData;
use App\Enums\OfferingType;
use App\Models\Catalog\CatalogBanner;
use App\Models\Catalog\CatalogCategory;
use App\Models\Catalog\CatalogProduct;
use App\Models\Catalog\CatalogVendor;
use App\Settings\CatalogSettings;
use App\Support\Database\SearchDialect;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Reads published home content from the catalog connection (docs/plan.md §5). */
final class HomeController
{
    public function __invoke(Request $request, ProductSearch $search, CatalogSettings $settings): View
    {
        // The same category list the header menu uses, loaded once for the request.
        $categories = collect($search->categoryTree())->map(
            fn (array $group): PublicCategoryData => PublicCategoryData::fromModel($group['category'])->withChildren(array_map(
                fn (CatalogCategory $child): PublicCategoryData => PublicCategoryData::fromModel($child),
                $group['children'],
            )),
        );

        $sortOptions = ['recommended' => 'Recommended', 'newest' => 'New arrivals'];
        if ($settings->show_indicative_prices_publicly) {
            $sortOptions['price_asc'] = 'Lowest prices';
        }
        $requestedSort = $request->query('products');
        $sort = is_string($requestedSort) && isset($sortOptions[$requestedSort]) ? $requestedSort : 'recommended';

        $products = CatalogProduct::query()->forPublicPages()
            ->when($sort === 'recommended', fn ($query) => $query->orderByDesc('is_featured'))
            ->when($sort === 'price_asc', fn ($query) => $query->orderByRaw(SearchDialect::orderNullsLast('price_min')))
            ->orderByRaw(SearchDialect::orderNullsLast('published_at', 'desc'))
            ->orderBy('slug')
            ->limit(4)
            ->get()
            ->map(fn (CatalogProduct $product) => PublicProductData::fromModel($product, $settings->show_indicative_prices_publicly));

        return view('storefront.home', [
            'categories' => $categories,
            'categoryCovers' => $search->categoryCovers(),
            'products' => $products,
            'productSort' => $sort,
            'productSortOptions' => $sortOptions,
            'showrooms' => $this->showrooms(),
            'collections' => $this->collections(),
            'banner' => $this->homeBanner(),
            'heroStats' => [
                ...$this->catalogCounts(),
                'categories' => $categories->count(),
                'collections' => $categories->sum(fn (PublicCategoryData $category): int => count($category->children)),
            ],
        ]);
    }

    /**
     * The numbers on the banner, from a single query: verified showrooms and published products.
     *
     * @return array{showrooms: int, products: int}
     */
    private function catalogCounts(): array
    {
        $row = DB::connection('catalog')->query()
            ->selectSub(CatalogVendor::query()->where('is_verified', true)->selectRaw('count(vendor_id)'), 'showrooms')
            ->selectSub(CatalogProduct::query()->selectRaw('count(product_id)'), 'products')
            ->first();

        return ['showrooms' => (int) ($row->showrooms ?? 0), 'products' => (int) ($row->products ?? 0)];
    }

    /** @return list<array{supplier: PublicVendorData, cover: ?string}> */
    private function showrooms(): array
    {
        $coverImages = CatalogProduct::query()
            ->select('images')
            ->whereColumn('vendor_id', 'catalog_vendors.vendor_id')
            ->whereJsonLength('images', '>', 0)
            ->orderByDesc('is_featured')
            ->orderByRaw(SearchDialect::orderNullsLast('published_at', 'desc'))
            ->orderBy('product_id')
            ->limit(1);

        return array_values(CatalogVendor::query()
            ->select(CatalogVendor::COLUMNS)
            ->addSelect(['cover_images' => $coverImages])
            ->withCasts(['cover_images' => 'array'])
            ->where('is_verified', true)
            ->orderByRaw('CASE WHEN video_url IS NOT NULL OR youtube_video_id IS NOT NULL THEN 0 ELSE 1 END')
            ->orderByDesc('product_count')
            ->orderBy('display_name')
            ->orderBy('vendor_id')
            ->limit(6)
            ->get()
            ->map(fn (CatalogVendor $vendor): array => [
                'supplier' => PublicVendorData::fromModel($vendor),
                'cover' => $this->imageUrl((array) $vendor->getAttribute('cover_images')),
            ])->all());
    }

    /** @return array<string, list<array{slug: string, name: string, image: ?string}>> */
    private function collections(): array
    {
        // One query for all three strips: the newest and featured products, sorted into each sourcing type (three each).
        $products = CatalogProduct::query()
            ->orderByDesc('is_featured')
            ->orderByRaw(SearchDialect::orderNullsLast('published_at', 'desc'))
            ->orderBy('product_id')
            ->limit(90)
            ->get(['slug', 'name', 'images', 'offering_types']);

        $collections = [];
        foreach (OfferingType::cases() as $offering) {
            $collections[$offering->value] = array_values($products
                ->filter(fn (CatalogProduct $product): bool => in_array($offering->value, (array) $product->offering_types, true))
                ->take(3)
                ->map(fn (CatalogProduct $product): array => [
                    'slug' => $product->slug,
                    'name' => $product->name,
                    'image' => $this->imageUrl($product->images),
                ])->all());
        }

        return $collections;
    }

    /** @param array<int|string, mixed> $images */
    private function imageUrl(array $images): ?string
    {
        $url = $images[0]['url'] ?? null;

        return is_string($url) ? $url : null;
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

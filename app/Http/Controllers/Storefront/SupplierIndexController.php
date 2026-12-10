<?php

namespace App\Http\Controllers\Storefront;

use App\Domain\Catalog\ProductSearch;
use App\Domain\Catalog\PublicVendorData;
use App\Enums\BusinessType;
use App\Models\Catalog\CatalogProduct;
use App\Models\Catalog\CatalogVendor;
use App\Support\Database\SearchDialect;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Suppliers (/suppliers): every approved supplier as a card, verified suppliers and those with the most products
 * first. A card's cover is a photo of one of the supplier's published products, and its play button opens the
 * supplier's approved video. Cards link to the supplier's profile, which lists their products. Read from the public
 * catalog copy only, so no contact details can appear.
 */
final class SupplierIndexController
{
    private const int PER_PAGE = 12;

    public function __invoke(Request $request, ProductSearch $search): View
    {
        $filters = [
            'q' => $this->filter($request, 'q'),
            'country' => strtoupper($this->filter($request, 'country')),
            'type' => $this->filter($request, 'type'),
            'category' => $this->filter($request, 'category'),
            'certification' => $this->filter($request, 'certification'),
            'verified' => $request->boolean('verified'),
        ];
        $active = array_filter($filters, static fn (string|bool $value): bool => $value !== '' && $value !== false);
        $categories = $search->categories();
        $countries = CatalogVendor::query()->whereNotNull('country_code')->distinct()->orderBy('country_code')->pluck('country_code');
        $query = CatalogVendor::query();

        if ($filters['q'] !== '') {
            $pattern = '%'.strtr(mb_strtolower($filters['q']), ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $query->where(function (Builder $matches) use ($pattern): void {
                $matches->whereRaw("LOWER(display_name) LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereHas('products', fn (Builder $products) => $products->whereRaw("LOWER(name) LIKE ? ESCAPE '!'", [$pattern]));
            });
        }
        if ($filters['country'] !== '') {
            $query->where('country_code', $filters['country']);
        }
        if ($filters['type'] !== '') {
            $query->where('business_type', $filters['type']);
        }
        if ($filters['verified']) {
            $query->where('is_verified', true);
        }
        if ($filters['category'] !== '') {
            $category = $search->category($filters['category']);
            $categoryIds = $category === null ? [] : $search->categoryIds($category);
            $query->where(function (Builder $matches) use ($categoryIds): void {
                $matches->whereHas('products', fn (Builder $products) => $products
                    ->where(fn (Builder $categories) => $categories->whereIn('category_id', $categoryIds)->orWhereIn('subcategory_id', $categoryIds)));
                foreach ($categoryIds as $id) {
                    $matches->orWhereJsonContains('category_ids', $id);
                }
            });
        }
        if ($filters['certification'] !== '') {
            $query->whereHas('products', fn (Builder $products) => $products->whereJsonContains('certifications', $filters['certification']));
        }

        $suppliers = $query
            ->orderByDesc('is_verified')
            ->orderByDesc('product_count')
            ->orderBy('display_name')
            ->orderBy('vendor_id')
            ->paginate(self::PER_PAGE, CatalogVendor::COLUMNS)
            ->appends($active);

        // Scan the public listings once per page for a brief profile and a cover. The sorted cursor also avoids
        // keeping an entire supplier catalog in memory when they have many products.
        $summaries = [];
        $ids = $suppliers->getCollection()->pluck('vendor_id')->all();
        if ($ids !== []) {
            $products = CatalogProduct::query()
                ->select(['product_id', 'vendor_id', 'name', 'images', 'certifications', 'min_moq', 'min_lead_time_days', 'unit'])
                ->whereIn('vendor_id', $ids)
                ->orderByDesc('is_featured')
                ->orderByRaw(SearchDialect::orderNullsLast('published_at', 'desc'))
                ->orderBy('product_id')
                ->cursor();
            foreach ($products as $product) {
                $summary = $summaries[$product->vendor_id] ?? ['cover' => null, 'products' => [], 'certifications' => [], 'moq' => null, 'unit' => null, 'lead' => null];
                if (count($summary['products']) < 3) {
                    $summary['products'][] = $product->name;
                }
                foreach ($product->certifications as $certification) {
                    if (is_string($certification) && trim($certification) !== '' && count($summary['certifications']) < 4) {
                        $summary['certifications'][$certification] = $certification;
                    }
                }
                if ($product->min_moq !== null && ($summary['moq'] === null || $product->min_moq < $summary['moq'])) {
                    $summary['moq'] = $product->min_moq;
                    $summary['unit'] = $product->unit;
                }
                if ($product->min_lead_time_days !== null && ($summary['lead'] === null || $product->min_lead_time_days < $summary['lead'])) {
                    $summary['lead'] = $product->min_lead_time_days;
                }
                $image = $product->images[0] ?? null;
                if ($summary['cover'] === null && is_array($image) && is_string($image['url'] ?? null)) {
                    $summary['cover'] = $image;
                }
                $summaries[$product->vendor_id] = $summary;
            }
        }

        return view('storefront.suppliers.index', [
            'suppliers' => $suppliers->through(fn (CatalogVendor $vendor): array => [
                'supplier' => PublicVendorData::fromModel($vendor),
                'summary' => $summaries[$vendor->vendor_id] ?? null,
            ]),
            'filters' => $filters,
            'isFiltered' => $active !== [],
            'countries' => $countries,
            'types' => BusinessType::cases(),
            'categories' => $categories,
            'certifications' => $search->certifications(),
        ]);
    }

    private function filter(Request $request, string $key): string
    {
        $value = $request->query($key);

        return is_string($value) ? mb_substr(trim($value), 0, 120) : '';
    }
}

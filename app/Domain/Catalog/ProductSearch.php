<?php

namespace App\Domain\Catalog;

use App\Models\Catalog\CatalogCategory;
use App\Models\Catalog\CatalogProduct;
use App\Models\Catalog\CatalogProductOffering;
use App\Models\Catalog\CatalogVendor;
use App\Support\Database\Dialect;
use App\Support\Database\SearchDialect;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Searches the public catalog for the listing, category, sourcing-type and supplier pages and for the API
 * (docs/plan.md §9.3–9.4). It reads only the `catalog` connection and names every column (PV-02). It is scoped to the
 * request, so the category list loads once however many parts of the page need it.
 */
final class ProductSearch
{
    /** @var Collection<int, CatalogCategory>|null */
    private ?Collection $categories = null;

    /** @var array<string, array{url: string, width: ?int, height: ?int}>|null */
    private ?array $covers = null;

    /** @return Collection<int, CatalogCategory> every active category, in display order */
    public function categories(): Collection
    {
        return $this->categories ??= CatalogCategory::query()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(CatalogCategory::COLUMNS);
    }

    /**
     * The attribute filters for a category (its top-level category's list), or none without a category.
     *
     * @return list<array{key: string, label: string, options: list<string>}>
     */
    public function attributeFilters(?CatalogCategory $category): array
    {
        return FilterAttributes::definitions($category, $this->categories());
    }

    /** @return list<string> certifications on published products, most common first (at most 30) */
    public function certifications(): array
    {
        $counts = [];
        foreach (CatalogProduct::query()->select(['product_id', 'certifications'])->limit(2000)->get() as $product) {
            foreach ((array) $product->certifications as $certification) {
                if (is_string($certification) && trim($certification) !== '') {
                    $counts[trim($certification)] = ($counts[trim($certification)] ?? 0) + 1;
                }
            }
        }
        arsort($counts);

        return array_slice(array_map('strval', array_keys($counts)), 0, 30);
    }

    /**
     * One photo for each top-level category, from its own products (featured first, then newest), so every category
     * tile and menu entry shows its own products. Loaded once per request.
     *
     * @return array<string, array{url: string, width: ?int, height: ?int}> keyed by category slug
     */
    public function categoryCovers(): array
    {
        if ($this->covers !== null) {
            return $this->covers;
        }

        $rootOf = [];
        $slugs = [];
        foreach ($this->categoryTree() as $group) {
            $slugs[$group['category']->id] = $group['category']->slug;
            $rootOf[$group['category']->id] = $group['category']->id;
            foreach ($group['children'] as $child) {
                $rootOf[$child->id] = $group['category']->id;
            }
        }

        $covers = [];
        $products = CatalogProduct::query()->select(['product_id', 'category_id', 'subcategory_id', 'images'])
            ->orderByDesc('is_featured')
            ->orderByRaw(SearchDialect::orderNullsLast('published_at', 'desc'))
            ->orderBy('product_id')
            ->limit(300)
            ->get();
        foreach ($products as $product) {
            $root = $rootOf[(int) $product->category_id] ?? $rootOf[(int) $product->subcategory_id] ?? null;
            $image = ((array) $product->images)[0] ?? null;
            if ($root !== null && ! isset($covers[$slugs[$root]]) && is_array($image) && is_string($image['url'] ?? null)) {
                $covers[$slugs[$root]] = [
                    'url' => $image['url'],
                    'width' => isset($image['width']) ? (int) $image['width'] : null,
                    'height' => isset($image['height']) ? (int) $image['height'] : null,
                ];
            }
        }

        return $this->covers = $covers;
    }

    public function category(string $slug): ?CatalogCategory
    {
        return $slug === '' ? null : $this->categories()->firstWhere('slug', $slug);
    }

    /** @return list<int> the category and its subcategories */
    public function categoryIds(CatalogCategory $category): array
    {
        return array_values([(int) $category->id, ...array_map('intval', $this->categories()->where('parent_id', $category->id)->pluck('id')->all())]);
    }

    /** @return list<array{category: CatalogCategory, children: list<CatalogCategory>}> top-level categories with their subcategories */
    public function categoryTree(): array
    {
        $categories = $this->categories();

        return array_values($categories->whereNull('parent_id')->map(fn (CatalogCategory $root): array => [
            'category' => $root,
            'children' => array_values($categories->where('parent_id', $root->id)->all()),
        ])->all());
    }

    /** @return Builder<CatalogProduct> the published products that match, sorted, with their supplier and category */
    public function query(ProductFilters $filters): Builder
    {
        $products = CatalogProduct::query()->forPublicPages();
        $term = '';

        if ($filters->search !== '') {
            $pattern = self::likePattern($filters->search);
            $term = Dialect::isPgsql() ? $filters->search : SearchDialect::booleanTerms($filters->search);
            $products->where(function (Builder $matches) use ($pattern, $term): void {
                $matches->whereRaw(SearchDialect::fullText(), [$term])
                    ->orWhereRaw(SearchDialect::contains('name'), [$pattern])
                    ->orWhereIn('vendor_id', CatalogVendor::query()->select('vendor_id')->whereRaw(SearchDialect::contains('display_name'), [$pattern]));
            });
        }

        if ($filters->category !== '') {
            $category = $this->category($filters->category);
            if ($category === null) {
                $products->whereRaw('false');
            } else {
                $ids = $this->categoryIds($category);
                $products->where(fn (Builder $matches) => $matches->whereIn('category_id', $ids)->orWhereIn('subcategory_id', $ids));
            }
        }

        if ($filters->supplier !== '') {
            $products->whereIn('vendor_id', CatalogVendor::query()->select('vendor_id')->where('slug', $filters->supplier));
        }
        if ($filters->origin !== '') {
            $products->where('country_of_origin', $filters->origin);
        }
        if ($filters->certification !== '') {
            $products->whereJsonContains('certifications', $filters->certification);
        }
        // Each attribute matches when the product has any one of the chosen values; every chosen attribute must match.
        foreach ($filters->attributes as $key => $values) {
            $products->where(function (Builder $matches) use ($key, $values): void {
                foreach ($values as $value) {
                    $matches->orWhereJsonContains('attributes->'.$key, $value);
                }
            });
        }
        if ($filters->verified) {
            $products->where('is_verified_supplier', true);
        }

        $matchOffering = static function (Builder $offers) use ($filters): void {
            if ($filters->offering !== null) {
                $offers->where('offering_type', $filters->offering->value);
            }
            if ($filters->maxMoq > 0) {
                $offers->where('moq', '<=', $filters->maxMoq);
            }
            if ($filters->minPrice !== '') {
                $offers->whereRaw('coalesce(price_max, price_min) >= ?', [$filters->minPrice]);
            }
            if ($filters->maxPrice !== '') {
                $offers->whereRaw('coalesce(price_min, price_max) <= ?', [$filters->maxPrice]);
            }
        };

        // With an offering filter, each product comes with its matching offerings, lowest minimum order first, so the
        // product card can show that offering's own terms.
        if ($filters->filtersOfferings()) {
            $matchingOfferings = CatalogProductOffering::query()->select('product_id');
            $matchOffering($matchingOfferings);
            $products->whereIn('product_id', $matchingOfferings)
                ->with(['offerings' => function (HasMany $offers) use ($matchOffering): void {
                    $offers->select(CatalogProductOffering::COLUMNS);
                    $matchOffering($offers->getQuery());
                    $offers->orderBy('moq')->orderBy('offering_type');
                }]);
        }
        if ($filters->invalidPriceRange()) {
            $products->whereRaw('false');
        }

        if ($filters->sort === 'recommended' && $filters->search !== '') {
            $products->orderByRaw(SearchDialect::relevance(), [$term]);
        }
        match ($filters->sort) {
            'price_asc' => $products->withMin(['offerings as matched_price' => $matchOffering], 'price_min')
                ->orderByRaw(SearchDialect::orderNullsLast('matched_price')),
            'price_desc' => $products->withMin(['offerings as matched_price' => $matchOffering], 'price_min')
                ->orderByRaw(SearchDialect::orderNullsLast('matched_price', 'desc')),
            'moq' => $products->withMin(['offerings as matched_moq' => $matchOffering], 'moq')
                ->orderByRaw(SearchDialect::orderNullsLast('matched_moq')),
            'newest' => $products,
            default => $products->orderByDesc('is_featured'),
        };

        return $products->orderByRaw(SearchDialect::orderNullsLast('published_at', 'desc'))->orderBy('product_id');
    }

    /**
     * Suggestions while a customer types in the search box (docs/plan.md §9.3): products, categories and suppliers
     * whose names match, within a category when one is chosen. Names that start with the term come first.
     *
     * @return array{products: list<CatalogProduct>, categories: list<CatalogCategory>, suppliers: list<CatalogVendor>}
     */
    public function suggest(string $term, ?CatalogCategory $within = null): array
    {
        $term = trim($term);
        if (mb_strlen($term) < 2) {
            return ['products' => [], 'categories' => [], 'suppliers' => []];
        }

        $pattern = self::likePattern($term);
        $prefix = self::likePattern($term, anywhere: false);
        $ids = $within === null ? null : $this->categoryIds($within);

        $products = CatalogProduct::query()
            ->select(['product_id', 'slug', 'name', 'images', 'category_id', 'is_featured'])
            ->where(fn (Builder $matches) => $matches
                ->whereRaw(SearchDialect::contains('name'), [$pattern])
                ->orWhereRaw(SearchDialect::fullText(), [Dialect::isPgsql() ? $term : SearchDialect::booleanTerms($term)]))
            ->when($ids !== null, fn (Builder $query) => $query
                ->where(fn (Builder $matches) => $matches->whereIn('category_id', $ids)->orWhereIn('subcategory_id', $ids)))
            // A name starting with the typed text sorts first.
            ->orderByRaw(SearchDialect::contains('name').' desc', [$prefix])
            ->orderByDesc('is_featured')
            ->orderBy('name')
            ->limit(6)
            ->get();

        $needle = mb_strtolower($term);
        $categories = $this->categories()
            ->filter(fn (CatalogCategory $category): bool => str_contains(mb_strtolower($category->name), $needle)
                && ($ids === null || in_array($category->id, $ids, true)))
            ->sortBy(fn (CatalogCategory $category): int => str_starts_with(mb_strtolower($category->name), $needle) ? 0 : 1)
            ->take(4);

        $suppliers = CatalogVendor::query()
            ->select(['vendor_id', 'slug', 'display_name', 'is_verified'])
            ->whereRaw(SearchDialect::contains('display_name'), [$pattern])
            ->when($ids !== null, fn (Builder $query) => $query->where(function (Builder $matches) use ($ids): void {
                foreach ($ids ?? [] as $id) {
                    $matches->orWhereJsonContains('category_ids', $id);
                }
            }))
            ->orderByRaw(SearchDialect::contains('display_name').' desc', [$prefix])
            ->orderBy('display_name')
            ->limit(4)
            ->get();

        return [
            'products' => array_values($products->all()),
            'categories' => array_values($categories->all()),
            'suppliers' => array_values($suppliers->all()),
        ];
    }

    /** A LIKE pattern for customer text, with the wildcards escaped ("!" is the escape character). */
    private static function likePattern(string $term, bool $anywhere = true): string
    {
        return ($anywhere ? '%' : '').strtr($term, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
    }
}

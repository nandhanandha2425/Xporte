<?php

namespace App\Models\Catalog;

use App\Models\Concerns\HasJsonDefaults;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A published product with customer prices only.
 *
 * @property array<int|string, mixed> $specifications
 * @property array<int|string, mixed> $variants
 * @property array<int|string, mixed> $images
 * @property array<int|string, mixed> $offering_types
 * @property array<int|string, mixed> $certifications
 * @property array<int|string, mixed> $tags
 */
class CatalogProduct extends CatalogModel
{
    use HasJsonDefaults;

    /** @var array<string, mixed> JSON columns MySQL cannot default in the schema. */
    protected array $jsonDefaults = ['certifications' => [], 'tags' => [], 'specifications' => [], 'variants' => [], 'images' => [], 'offering_types' => [], 'attributes' => []];

    protected $table = 'catalog_products';

    protected $primaryKey = 'product_id';

    /** Every column public pages read: all of them except the search index (PV-02, no select *). */
    public const array COLUMNS = [
        'product_id', 'vendor_id', 'slug', 'name', 'short_description', 'description_html', 'category_id', 'subcategory_id',
        'unit', 'country_of_origin', 'packaging_details', 'certifications', 'tags', 'specifications', 'variants', 'images',
        'youtube_video_id', 'offering_types', 'price_min', 'price_max', 'min_moq', 'min_lead_time_days', 'sample_available',
        'customization_available', 'is_featured', 'is_verified_supplier', 'in_stock', 'published_at', 'updated_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'certifications' => 'array',
            'tags' => 'array',
            'specifications' => 'array',
            'variants' => 'array',
            'images' => 'array',
            'offering_types' => 'array',
            'attributes' => 'array',
            'price_min' => 'decimal:2',
            'price_max' => 'decimal:2',
            'min_moq' => 'integer',
            'min_lead_time_days' => 'integer',
            'sample_available' => 'boolean',
            'customization_available' => 'boolean',
            'is_featured' => 'boolean',
            'is_verified_supplier' => 'boolean',
            'in_stock' => 'boolean',
            'published_at' => 'datetime',
        ];
    }

    /**
     * Public columns with the supplier and category, and optionally the offerings (lowest minimum order first), each
     * with named columns.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function forPublicPages(Builder $query, bool $withOfferings = false): void
    {
        $query->select(array_map(fn (string $column): string => 'catalog_products.'.$column, self::COLUMNS))
            ->with([
                'vendor' => fn (BelongsTo $vendor) => $vendor->select(CatalogVendor::COLUMNS),
                'category' => fn (BelongsTo $category) => $category->select(CatalogCategory::COLUMNS),
            ]);

        if ($withOfferings) {
            $query->with(['offerings' => fn (HasMany $offerings) => $offerings->select(CatalogProductOffering::COLUMNS)
                ->orderBy('moq')->orderBy('offering_type')]);
        }
    }

    /** @return BelongsTo<CatalogVendor, $this> */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(CatalogVendor::class, 'vendor_id', 'vendor_id');
    }

    /** @return BelongsTo<CatalogCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(CatalogCategory::class, 'category_id');
    }

    /** @return HasMany<CatalogProductOffering, $this> */
    public function offerings(): HasMany
    {
        return $this->hasMany(CatalogProductOffering::class, 'product_id', 'product_id');
    }
}

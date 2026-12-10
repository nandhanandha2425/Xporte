<?php

namespace App\Models\Catalog;

use App\Models\Concerns\HasJsonDefaults;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A supplier as customers see it: name, logo, description, video, badge, business type, categories.
 *
 * @property array<int|string, mixed> $category_ids
 * @property list<string>|null $showroom_images
 */
class CatalogVendor extends CatalogModel
{
    use HasJsonDefaults;

    /** @var array<string, mixed> JSON columns MySQL cannot default in the schema. */
    protected array $jsonDefaults = ['category_ids' => []];

    protected $table = 'catalog_vendors';

    protected $primaryKey = 'vendor_id';

    /** @var list<string> */
    public const array COLUMNS = [
        'vendor_id', 'slug', 'display_name', 'logo_url', 'logo_placeholder', 'description', 'youtube_video_id', 'video_url', 'is_verified',
        'business_type', 'year_established', 'country_code', 'category_ids', 'showroom_images', 'product_count', 'published_at', 'updated_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'is_verified' => 'boolean',
            'year_established' => 'integer',
            'category_ids' => 'array',
            'showroom_images' => 'array',
            'product_count' => 'integer',
            'published_at' => 'datetime',
        ];
    }

    /** @return HasMany<CatalogProduct, $this> */
    public function products(): HasMany
    {
        return $this->hasMany(CatalogProduct::class, 'vendor_id', 'vendor_id');
    }
}

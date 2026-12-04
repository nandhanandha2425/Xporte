<?php

namespace App\Models\Catalog;

use Illuminate\Database\Eloquent\Relations\HasMany;

/** A supplier as customers see it: name, logo, description, video, badge, business type, categories. */
class CatalogVendor extends CatalogModel
{
    protected $table = 'catalog_vendors';

    protected $primaryKey = 'vendor_id';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'is_verified' => 'boolean',
            'year_established' => 'integer',
            'category_ids' => 'array',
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

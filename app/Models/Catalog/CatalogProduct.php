<?php

namespace App\Models\Catalog;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A published product with customer prices only. */
class CatalogProduct extends CatalogModel
{
    protected $table = 'catalog_products';

    protected $primaryKey = 'product_id';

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

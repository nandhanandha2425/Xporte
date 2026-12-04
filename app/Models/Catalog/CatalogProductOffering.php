<?php

namespace App\Models\Catalog;

use App\Enums\OfferingType;
use App\Enums\StockStatus;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One offering of a published product, with customer prices and public stock status. */
class CatalogProductOffering extends CatalogModel
{
    protected $table = 'catalog_product_offerings';

    public $incrementing = true;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'offering_type' => OfferingType::class,
            'price_min' => 'decimal:2',
            'price_max' => 'decimal:2',
            'price_tiers' => 'array',
            'moq' => 'integer',
            'lead_time_min_days' => 'integer',
            'lead_time_max_days' => 'integer',
            'sample_available' => 'boolean',
            'sample_price' => 'decimal:2',
            'customization_moq' => 'integer',
            'customizations' => 'array',
            'available_from' => 'date',
            'estimated_delivery_date' => 'date',
            'package_quantity' => 'integer',
            'stock_status' => StockStatus::class,
            'available_quantity' => 'integer',
            'remaining_capacity' => 'integer',
            'monthly_capacity' => 'integer',
        ];
    }

    /** @return BelongsTo<CatalogProduct, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(CatalogProduct::class, 'product_id', 'product_id');
    }
}

<?php

namespace App\Models\Catalog;

use App\Enums\OfferingType;
use App\Enums\StockStatus;
use App\Models\Concerns\HasJsonDefaults;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One offering of a published product, with customer prices and public stock status.
 *
 * @property array<int|string, mixed> $price_tiers
 * @property array<int|string, mixed> $customizations
 */
class CatalogProductOffering extends CatalogModel
{
    use HasJsonDefaults;

    /** @var array<string, mixed> JSON columns MySQL cannot default in the schema. */
    protected array $jsonDefaults = ['price_tiers' => [], 'customizations' => []];

    protected $table = 'catalog_product_offerings';

    public $incrementing = true;

    /** @var list<string> */
    public const array COLUMNS = [
        'id', 'product_id', 'offering_type', 'price_min', 'price_max', 'price_tiers', 'moq', 'lead_time_min_days',
        'lead_time_max_days', 'sample_available', 'sample_price', 'customization_moq', 'customizations', 'available_from',
        'estimated_delivery_date', 'production_specs', 'package_quantity', 'stock_status', 'available_quantity',
        'remaining_capacity', 'monthly_capacity', 'updated_at',
    ];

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

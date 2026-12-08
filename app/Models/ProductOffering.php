<?php

namespace App\Models;

use App\Enums\OfferingType;
use App\Models\Concerns\BelongsToVendor;
use Database\Factories\ProductOfferingFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** The terms of one offering type within a revision (docs/plan.md §4). Vendor prices (I) are hidden; customers see only marked-up prices from the catalog copy. */
class ProductOffering extends Model
{
    /** @use HasFactory<ProductOfferingFactory> */
    use BelongsToVendor, HasFactory;

    /** @var list<string> */
    protected $fillable = ['revision_id', 'vendor_id', 'offering_type', 'vendor_price_min', 'vendor_price_max', 'moq', 'lead_time_min_days', 'lead_time_max_days', 'sample_available', 'sample_vendor_price', 'customization_moq', 'available_from', 'estimated_delivery_date', 'production_specs', 'package_quantity', 'notes'];

    /** @var list<string> */
    protected $hidden = ['vendor_price_min', 'vendor_price_max', 'sample_vendor_price'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'offering_type' => OfferingType::class,
            'vendor_price_min' => 'decimal:2',
            'vendor_price_max' => 'decimal:2',
            'moq' => 'integer',
            'lead_time_min_days' => 'integer',
            'lead_time_max_days' => 'integer',
            'sample_available' => 'boolean',
            'sample_vendor_price' => 'decimal:2',
            'customization_moq' => 'integer',
            'available_from' => 'date',
            'estimated_delivery_date' => 'date',
            'package_quantity' => 'integer',
        ];
    }

    /** @return BelongsTo<ProductRevision, $this> */
    public function revision(): BelongsTo
    {
        return $this->belongsTo(ProductRevision::class, 'revision_id');
    }

    /** @return HasMany<ProductOfferingPriceTier, $this> */
    public function priceTiers(): HasMany
    {
        return $this->hasMany(ProductOfferingPriceTier::class, 'offering_id');
    }

    /** @return HasMany<ProductCustomization, $this> */
    public function customizations(): HasMany
    {
        return $this->hasMany(ProductCustomization::class, 'offering_id');
    }
}

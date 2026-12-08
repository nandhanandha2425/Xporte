<?php

namespace App\Models;

use App\Models\Concerns\BelongsToVendor;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A quantity price tier of an offering, in the vendor's internal price (I). */
class ProductOfferingPriceTier extends Model
{
    use BelongsToVendor;

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = ['offering_id', 'vendor_id', 'min_qty', 'max_qty', 'vendor_unit_price'];

    /** @var list<string> */
    protected $hidden = ['vendor_unit_price'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'min_qty' => 'integer',
            'max_qty' => 'integer',
            'vendor_unit_price' => 'decimal:2',
        ];
    }

    /** @return BelongsTo<ProductOffering, $this> */
    public function offering(): BelongsTo
    {
        return $this->belongsTo(ProductOffering::class, 'offering_id');
    }
}

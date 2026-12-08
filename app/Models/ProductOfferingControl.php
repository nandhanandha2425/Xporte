<?php

namespace App\Models;

use App\Enums\OfferingType;
use App\Models\Concerns\BelongsToVendor;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Pause or resume one offering type of a product, instantly (docs/plan.md §4). */
class ProductOfferingControl extends Model
{
    use BelongsToVendor;

    /** @var list<string> */
    protected $fillable = ['product_id', 'vendor_id', 'offering_type', 'is_paused', 'pause_reason', 'paused_at', 'paused_by'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'offering_type' => OfferingType::class,
            'is_paused' => 'boolean',
            'paused_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}

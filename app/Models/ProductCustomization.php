<?php

namespace App\Models;

use App\Enums\ChargeBasis;
use App\Enums\CustomizationKind;
use App\Models\Concerns\BelongsToVendor;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A customisation option of an offering, with the vendor's internal extra charge (I). */
class ProductCustomization extends Model
{
    use BelongsToVendor;

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = ['offering_id', 'vendor_id', 'kind', 'description', 'vendor_extra_charge', 'charge_basis', 'min_qty', 'sort_order'];

    /** @var list<string> */
    protected $hidden = ['vendor_extra_charge'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'kind' => CustomizationKind::class,
            'charge_basis' => ChargeBasis::class,
            'vendor_extra_charge' => 'decimal:2',
            'min_qty' => 'integer',
            'sort_order' => 'integer',
        ];
    }

    /** @return BelongsTo<ProductOffering, $this> */
    public function offering(): BelongsTo
    {
        return $this->belongsTo(ProductOffering::class, 'offering_id');
    }
}

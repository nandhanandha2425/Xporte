<?php

namespace App\Models;

use App\Enums\ChargeKind;
use App\Models\Concerns\BelongsToCustomer;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An extra charge on an offer (shipping, packaging, ...). The vendor cost (I) is hidden. */
class QuotationOfferCharge extends Model
{
    use BelongsToCustomer;

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = ['offer_id', 'customer_id', 'kind', 'description', 'vendor_cost', 'customer_amount', 'gst_rate', 'sort_order'];

    /** @var list<string> */
    protected $hidden = ['vendor_cost'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'kind' => ChargeKind::class,
            'vendor_cost' => 'decimal:2',
            'customer_amount' => 'decimal:2',
            'gst_rate' => 'decimal:2',
            'sort_order' => 'integer',
        ];
    }

    /** @return BelongsTo<QuotationOffer, $this> */
    public function offer(): BelongsTo
    {
        return $this->belongsTo(QuotationOffer::class, 'offer_id');
    }
}

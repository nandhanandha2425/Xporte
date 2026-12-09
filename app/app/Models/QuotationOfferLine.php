<?php

namespace App\Models;

use App\Enums\OfferingType;
use App\Models\Concerns\BelongsToCustomer;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A priced line of an offer. Vendor cost, markup and supplier (I) are hidden. */
class QuotationOfferLine extends Model
{
    use BelongsToCustomer;

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = ['offer_id', 'customer_id', 'quotation_item_id', 'response_line_id', 'supplier_vendor_id', 'description', 'offering_type', 'hsn_code', 'quantity', 'unit', 'vendor_unit_cost', 'markup_percent', 'markup_fixed', 'customer_unit_price', 'price_overridden', 'override_reason', 'moq_override_reason', 'gst_rate', 'line_total', 'sort_order'];

    /** @var list<string> */
    protected $hidden = ['supplier_vendor_id', 'response_line_id', 'vendor_unit_cost', 'markup_percent', 'markup_fixed', 'override_reason', 'moq_override_reason'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'offering_type' => OfferingType::class,
            'quantity' => 'integer',
            'vendor_unit_cost' => 'decimal:2',
            'markup_percent' => 'decimal:4',
            'markup_fixed' => 'decimal:2',
            'customer_unit_price' => 'decimal:2',
            'price_overridden' => 'boolean',
            'gst_rate' => 'decimal:2',
            'line_total' => 'decimal:2',
            'sort_order' => 'integer',
        ];
    }

    /** @return BelongsTo<QuotationOffer, $this> */
    public function offer(): BelongsTo
    {
        return $this->belongsTo(QuotationOffer::class, 'offer_id');
    }

    /** @return BelongsTo<QuotationItem, $this> */
    public function quotationItem(): BelongsTo
    {
        return $this->belongsTo(QuotationItem::class);
    }

    /** @return BelongsTo<QuotationResponseLine, $this> */
    public function responseLine(): BelongsTo
    {
        return $this->belongsTo(QuotationResponseLine::class, 'response_line_id');
    }

    /** @return BelongsTo<Vendor, $this> */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Vendor::class, 'supplier_vendor_id');
    }
}

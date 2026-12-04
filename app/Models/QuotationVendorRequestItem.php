<?php

namespace App\Models;

use App\Enums\OfferingType;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A vendor-safe copy of a quotation item, sent to one vendor. */
class QuotationVendorRequestItem extends Model
{
    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = ['request_id', 'vendor_id', 'quotation_item_id', 'product_id', 'product_name', 'offering_type', 'variant_notes', 'quantity', 'unit', 'sort_order'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'offering_type' => OfferingType::class,
            'quantity' => 'integer',
            'sort_order' => 'integer',
        ];
    }

    /** @return BelongsTo<QuotationVendorRequest, $this> */
    public function request(): BelongsTo
    {
        return $this->belongsTo(QuotationVendorRequest::class, 'request_id');
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}

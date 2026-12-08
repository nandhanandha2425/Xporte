<?php

namespace App\Models;

use App\Models\Concerns\HasJsonDefaults;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A vendor's price for one request item (I). */
class QuotationResponseLine extends Model
{
    use HasJsonDefaults;

    /** @var array<string, mixed> JSON columns MySQL cannot default in the schema. */
    protected array $jsonDefaults = ['price_tiers' => []];

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = ['response_id', 'vendor_id', 'request_item_id', 'unit_price', 'price_tiers', 'moq', 'lead_time_days', 'notes'];

    /** @var list<string> */
    protected $hidden = ['unit_price', 'price_tiers'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'unit_price' => 'decimal:2',
            'price_tiers' => 'array',
            'moq' => 'integer',
            'lead_time_days' => 'integer',
        ];
    }

    /** @return BelongsTo<QuotationResponse, $this> */
    public function response(): BelongsTo
    {
        return $this->belongsTo(QuotationResponse::class, 'response_id');
    }

    /** @return BelongsTo<QuotationVendorRequestItem, $this> */
    public function requestItem(): BelongsTo
    {
        return $this->belongsTo(QuotationVendorRequestItem::class, 'request_item_id');
    }
}

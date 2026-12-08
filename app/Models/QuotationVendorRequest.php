<?php

namespace App\Models;

use App\Enums\VendorRequestStatus;
use App\Models\Concerns\BelongsToVendor;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A request sent to one vendor (docs/plan.md §8.4, v2.1 #6). Holds a vendor-safe snapshot only; vendors read it through vendor_quotation_briefs. */
class QuotationVendorRequest extends Model
{
    use BelongsToVendor;

    /** @var list<string> */
    protected $fillable = ['quotation_id', 'vendor_id', 'quotation_code', 'delivery_city', 'delivery_state_code', 'delivery_country_code', 'expected_by', 'share_budget', 'shared_budget', 'currency', 'brief', 'respond_by', 'assigned_by', 'assigned_at'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => VendorRequestStatus::class,
            'expected_by' => 'date',
            'share_budget' => 'boolean',
            'shared_budget' => 'decimal:2',
            'respond_by' => 'datetime',
            'assigned_at' => 'datetime',
            'reminded_at' => 'datetime',
            'overdue_notified_at' => 'datetime',
            'extended_count' => 'integer',
            'responded_at' => 'datetime',
            'responded_late' => 'boolean',
            'declined_at' => 'datetime',
            'withdrawn_at' => 'datetime',
            'lock_version' => 'integer',
        ];
    }

    /** @return BelongsTo<Quotation, $this> */
    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class);
    }

    /** @return BelongsTo<Vendor, $this> */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    /** @return HasMany<QuotationVendorRequestItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(QuotationVendorRequestItem::class, 'request_id');
    }

    /** @return HasMany<QuotationVendorRequestMedia, $this> */
    public function sharedMedia(): HasMany
    {
        return $this->hasMany(QuotationVendorRequestMedia::class, 'request_id');
    }

    /** @return HasMany<QuotationResponse, $this> */
    public function responses(): HasMany
    {
        return $this->hasMany(QuotationResponse::class, 'request_id');
    }

    /** @return HasMany<QuotationMessage, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(QuotationMessage::class, 'vendor_request_id');
    }
}

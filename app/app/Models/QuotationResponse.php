<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A vendor's response to a request, with its own internal prices (I). */
class QuotationResponse extends Model
{
    /** @var list<string> */
    protected $fillable = ['request_id', 'vendor_id', 'moq', 'lead_time_min_days', 'lead_time_max_days', 'valid_until', 'shipping_cost', 'payment_terms', 'delivery_terms', 'notes'];

    /** @var list<string> */
    protected $hidden = ['shipping_cost'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'is_current' => 'boolean',
            'moq' => 'integer',
            'lead_time_min_days' => 'integer',
            'lead_time_max_days' => 'integer',
            'valid_until' => 'date',
            'shipping_cost' => 'decimal:2',
            'entered_by_admin' => 'boolean',
            'is_late' => 'boolean',
            'submitted_at' => 'datetime',
            'lock_version' => 'integer',
        ];
    }

    /** @return BelongsTo<QuotationVendorRequest, $this> */
    public function request(): BelongsTo
    {
        return $this->belongsTo(QuotationVendorRequest::class, 'request_id');
    }

    /** @return HasMany<QuotationResponseLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(QuotationResponseLine::class, 'response_id');
    }

    /** @return BelongsTo<User, $this> */
    public function enteredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'entered_by');
    }
}

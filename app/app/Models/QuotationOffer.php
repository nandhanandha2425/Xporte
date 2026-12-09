<?php

namespace App\Models;

use App\Enums\OfferStatus;
use App\Enums\TaxTreatment;
use App\Models\Concerns\BelongsToCustomer;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

/**
 * One immutable commercial offer revision after sending (docs/plan.md §7).
 *
 * @property Carbon|null $sent_at
 */
class QuotationOffer extends Model implements HasMedia
{
    use BelongsToCustomer, InteractsWithMedia;

    /** @var list<string> */
    protected $fillable = ['quotation_id', 'customer_id', 'revision', 'number', 'place_of_supply_state_code', 'tax_treatment', 'tax_basis', 'tax_overridden', 'tax_override_reason', 'supplier_gstin', 'bill_to', 'ship_to', 'currency', 'valid_until', 'lead_time_text', 'payment_terms', 'delivery_terms', 'warranty_terms', 'packaging_terms', 'other_terms', 'customer_notes'];

    /** @var list<string> */
    protected $hidden = ['total_vendor_cost', 'margin_amount', 'verification_token_hash', 'pdf_sha256', 'created_by', 'sent_by', 'tax_basis', 'tax_override_reason'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => OfferStatus::class,
            'tax_treatment' => TaxTreatment::class,
            'revision' => 'integer',
            'tax_overridden' => 'boolean',
            'prices_include_gst' => 'boolean',
            'bill_to' => 'array',
            'ship_to' => 'array',
            'subtotal' => 'decimal:2',
            'taxable_value' => 'decimal:2',
            'cgst_amount' => 'decimal:2',
            'sgst_amount' => 'decimal:2',
            'utgst_amount' => 'decimal:2',
            'igst_amount' => 'decimal:2',
            'round_off' => 'decimal:2',
            'grand_total' => 'decimal:2',
            'total_vendor_cost' => 'decimal:2',
            'margin_amount' => 'decimal:2',
            'valid_until' => 'date',
            'sent_at' => 'datetime',
            'responded_at' => 'datetime',
            'accepted_at' => 'datetime',
            'rejected_at' => 'datetime',
            'expired_at' => 'datetime',
            'expiry_reminded_at' => 'datetime',
            'withdrawn_at' => 'datetime',
            'superseded_at' => 'datetime',
            'lock_version' => 'integer',
        ];
    }

    /** @return BelongsTo<Quotation, $this> */
    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class);
    }

    /** @return HasMany<QuotationOfferLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(QuotationOfferLine::class, 'offer_id');
    }

    /** @return HasMany<QuotationOfferCharge, $this> */
    public function charges(): HasMany
    {
        return $this->hasMany(QuotationOfferCharge::class, 'offer_id');
    }

    /** @return BelongsTo<Media, $this> */
    public function pdf(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'pdf_media_id');
    }
}

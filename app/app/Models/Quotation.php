<?php

namespace App\Models;

use App\Enums\Priority;
use App\Enums\QuotationSource;
use App\Enums\QuotationStatus;
use App\Models\Concerns\BelongsToCustomer;
use Database\Factories\QuotationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

/** A quotation request (docs/plan.md §4, §8.3, §8.4). Status changes go through QuotationWorkflow only. The contact snapshot is never shown to vendors. */
class Quotation extends Model implements HasMedia
{
    /** @use HasFactory<QuotationFactory> */
    use BelongsToCustomer, HasFactory, InteractsWithMedia;

    /** Customer identity fields that must never reach a vendor (PV-05). */
    public const array CONTACT_FIELDS = ['contact_name', 'contact_company', 'contact_email', 'contact_phone', 'contact_gstin'];

    /** @var list<string> */
    protected $fillable = ['contact_name', 'contact_company', 'contact_email', 'contact_phone', 'contact_gstin', 'delivery_city', 'delivery_state_code', 'delivery_pincode', 'delivery_country_code', 'expected_by', 'requirements', 'target_budget', 'currency'];

    /** @var list<string> */
    protected $hidden = ['target_budget', 'spam_score', 'flagged_spam', 'ip_hash', 'owner_id', 'priority', 'next_follow_up_at'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => QuotationStatus::class,
            'source' => QuotationSource::class,
            'priority' => Priority::class,
            'expected_by' => 'date',
            'target_budget' => 'decimal:2',
            'next_follow_up_at' => 'datetime',
            'spam_score' => 'integer',
            'flagged_spam' => 'boolean',
            'verified_at' => 'datetime',
            'closed_at' => 'datetime',
            'lock_version' => 'integer',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /** @return HasMany<QuotationItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(QuotationItem::class);
    }

    /** @return HasMany<QuotationVendorRequest, $this> */
    public function vendorRequests(): HasMany
    {
        return $this->hasMany(QuotationVendorRequest::class);
    }

    /** @return HasMany<QuotationOffer, $this> */
    public function offers(): HasMany
    {
        return $this->hasMany(QuotationOffer::class);
    }

    /** @return BelongsTo<QuotationOffer, $this> */
    public function acceptedOffer(): BelongsTo
    {
        return $this->belongsTo(QuotationOffer::class, 'accepted_offer_id');
    }

    /** @return HasMany<QuotationFollowUp, $this> */
    public function followUps(): HasMany
    {
        return $this->hasMany(QuotationFollowUp::class);
    }

    /** @return HasMany<QuotationMessage, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(QuotationMessage::class);
    }

    /** @return HasMany<QuotationStatusHistory, $this> */
    public function statusHistory(): HasMany
    {
        return $this->hasMany(QuotationStatusHistory::class);
    }

    /** @return HasMany<QuotationTrackingToken, $this> */
    public function trackingTokens(): HasMany
    {
        return $this->hasMany(QuotationTrackingToken::class);
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('reference_images');
        $this->addMediaCollection('specifications');
    }
}

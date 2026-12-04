<?php

namespace App\Models;

use App\Enums\MessageChannel;
use App\Enums\ModerationStatus;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A message in one of the two admin-mediated channels (docs/plan.md §5). There is no customer-vendor channel. */
class QuotationMessage extends Model
{
    /** @var list<string> */
    protected $fillable = ['quotation_id', 'channel', 'vendor_request_id', 'vendor_id', 'customer_id', 'sender_id', 'sender_role', 'body', 'relayed_from_id', 'sent_at'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'channel' => MessageChannel::class,
            'moderation_status' => ModerationStatus::class,
            'sent_at' => 'datetime',
            'read_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Quotation, $this> */
    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class);
    }

    /** @return BelongsTo<QuotationVendorRequest, $this> */
    public function vendorRequest(): BelongsTo
    {
        return $this->belongsTo(QuotationVendorRequest::class, 'vendor_request_id');
    }

    /** @return BelongsTo<User, $this> */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    /** @return BelongsTo<QuotationMessage, $this> */
    public function relayedFrom(): BelongsTo
    {
        return $this->belongsTo(QuotationMessage::class, 'relayed_from_id');
    }
}

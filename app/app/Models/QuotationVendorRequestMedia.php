<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A file the admin chose to share with a vendor, after moderation cleared it. */
class QuotationVendorRequestMedia extends Model
{
    protected $table = 'quotation_vendor_request_media';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = ['request_id', 'vendor_id', 'media_id', 'shared_by', 'shared_at'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'shared_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<QuotationVendorRequest, $this> */
    public function request(): BelongsTo
    {
        return $this->belongsTo(QuotationVendorRequest::class, 'request_id');
    }

    /** @return BelongsTo<Media, $this> */
    public function media(): BelongsTo
    {
        return $this->belongsTo(Media::class);
    }
}

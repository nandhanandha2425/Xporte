<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A tracking link token (v2.1 #5). Only the SHA-256 of the token is stored. */
class QuotationTrackingToken extends Model
{
    public const ?string UPDATED_AT = null;

    /** @var list<string> */
    protected $fillable = ['quotation_id', 'token_hash', 'expires_at'];

    /** @var list<string> */
    protected $hidden = ['token_hash'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'last_used_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Quotation, $this> */
    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class);
    }
}

<?php

namespace App\Models;

use App\Enums\QuotationStatus;
use App\Models\Concerns\BelongsToCustomer;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One status change of a quotation. Append-only. */
class QuotationStatusHistory extends Model
{
    use BelongsToCustomer;

    protected $table = 'quotation_status_history';

    public const ?string UPDATED_AT = null;

    /** @var list<string> */
    protected $fillable = ['quotation_id', 'customer_id', 'from_status', 'to_status', 'actor_id', 'reason', 'customer_visible', 'metadata'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'from_status' => QuotationStatus::class,
            'to_status' => QuotationStatus::class,
            'customer_visible' => 'boolean',
            'metadata' => 'array',
        ];
    }

    /** @return BelongsTo<Quotation, $this> */
    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class);
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}

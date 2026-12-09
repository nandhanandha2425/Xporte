<?php

namespace App\Models;

use App\Enums\FollowUpChannel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A planned admin follow-up (docs/plan.md §8.5). Staff-only. */
class QuotationFollowUp extends Model
{
    /** @var list<string> */
    protected $fillable = ['quotation_id', 'owner_id', 'due_at', 'channel', 'note'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'due_at' => 'datetime',
            'channel' => FollowUpChannel::class,
            'notified_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Quotation, $this> */
    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class);
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /** @return BelongsTo<User, $this> */
    public function completedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by');
    }
}

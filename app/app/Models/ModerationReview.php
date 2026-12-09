<?php

namespace App\Models;

use App\Enums\ReviewDecision;
use Illuminate\Database\Eloquent\Model as EloquentModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** An admin's moderation decision. */
class ModerationReview extends Model
{
    public const ?string UPDATED_AT = null;

    /** @var list<string> */
    protected $fillable = ['reviewable_type', 'reviewable_id', 'scan_id', 'decision', 'reason', 'reviewer_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'decision' => ReviewDecision::class,
        ];
    }

    /** @return MorphTo<EloquentModel, $this> */
    public function reviewable(): MorphTo
    {
        return $this->morphTo();
    }

    /** @return BelongsTo<ModerationScan, $this> */
    public function scan(): BelongsTo
    {
        return $this->belongsTo(ModerationScan::class);
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }
}

<?php

namespace App\Models;

use App\Enums\YoutubeVideoStatus;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Review status of a YouTube video used on a profile or product (v2.1 #9). */
class YoutubeVideo extends Model
{
    /** @var list<string> */
    protected $fillable = ['video_id', 'title', 'channel_title', 'channel_id', 'description_hash', 'status', 'is_public', 'is_embeddable', 'last_checked_at', 'changed_at'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => YoutubeVideoStatus::class,
            'is_public' => 'boolean',
            'is_embeddable' => 'boolean',
            'approved_at' => 'datetime',
            'last_checked_at' => 'datetime',
            'changed_at' => 'datetime',
        ];
    }

    public function isVisible(): bool
    {
        return $this->is_public !== false && $this->is_embeddable === true
            && in_array($this->status, [YoutubeVideoStatus::Approved, YoutubeVideoStatus::ChangedAfterApproval], true);
    }

    /** @return BelongsTo<User, $this> */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}

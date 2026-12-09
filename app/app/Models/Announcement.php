<?php

namespace App\Models;

use App\Enums\AnnouncementAudience;

/** A notice for website visitors, vendors or both. */
class Announcement extends Model
{
    /** @var list<string> */
    protected $fillable = ['title', 'body', 'audience', 'level', 'is_active', 'starts_at', 'ends_at'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'audience' => AnnouncementAudience::class,
            'is_active' => 'boolean',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }
}

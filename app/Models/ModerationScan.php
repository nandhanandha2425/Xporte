<?php

namespace App\Models;

use App\Enums\ScanStatus;
use Illuminate\Database\Eloquent\Model as EloquentModel;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** One scan of a piece of content (docs/plan.md §6). */
class ModerationScan extends Model
{
    /** @var list<string> */
    protected $fillable = ['scannable_type', 'scannable_id', 'field', 'scanner', 'status', 'outcome', 'findings', 'tool_versions', 'error', 'started_at', 'finished_at'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => ScanStatus::class,
            'findings' => 'array',
            'tool_versions' => 'array',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    /** @return MorphTo<EloquentModel, $this> */
    public function scannable(): MorphTo
    {
        return $this->morphTo();
    }
}

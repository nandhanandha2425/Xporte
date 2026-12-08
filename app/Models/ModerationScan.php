<?php

namespace App\Models;

use App\Enums\ScanStatus;
use App\Models\Concerns\HasJsonDefaults;
use Illuminate\Database\Eloquent\Model as EloquentModel;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** One scan of a piece of content (docs/plan.md §6).
 *
 * @property array<int|string, mixed> $findings
 */
class ModerationScan extends Model
{
    use HasJsonDefaults;

    /** @var array<string, mixed> JSON columns MySQL cannot default in the schema. */
    protected array $jsonDefaults = ['findings' => []];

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

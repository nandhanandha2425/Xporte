<?php

namespace App\Models;

use App\Support\Database\DatabaseContext;
use Spatie\Activitylog\Models\Activity as BaseActivity;

/**
 * An audit log entry (docs/plan.md §4 activity_log). The table is append-only: entries are written in the system
 * context whatever the current user, and staff may only read them.
 */
class Activity extends BaseActivity
{
    /** @param  array<string, mixed>  $options */
    public function save(array $options = []): bool
    {
        return app(DatabaseContext::class)->asSystem(fn (): bool => parent::save($options));
    }
}

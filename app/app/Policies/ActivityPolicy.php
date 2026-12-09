<?php

namespace App\Policies;

use App\Auth\Permissions as P;
use App\Models\Activity;
use App\Models\User;

/** The audit log is read-only for everyone. */
class ActivityPolicy extends Policy
{
    public static function staffAbilities(): array
    {
        return [
            'viewAny' => P::ACTIVITY_LOG_VIEW,
            'view' => P::ACTIVITY_LOG_VIEW,
        ];
    }

    public function viewAny(User $user): bool
    {
        return $this->staffMay($user, 'viewAny');
    }

    public function view(User $user, Activity $activity): bool
    {
        return $this->staffMay($user, 'view');
    }

    public function update(User $user, Activity $activity): bool
    {
        return false;
    }

    public function delete(User $user, Activity $activity): bool
    {
        return false;
    }
}

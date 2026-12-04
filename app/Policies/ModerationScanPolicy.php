<?php

namespace App\Policies;

use App\Auth\Permissions as P;
use App\Models\ModerationScan;
use App\Models\User;

/** The moderation queue (docs/plan.md §6). */
class ModerationScanPolicy extends Policy
{
    public static function staffAbilities(): array
    {
        return [
            'viewAny' => P::MODERATION_VIEW,
            'view' => P::MODERATION_VIEW,
            'review' => P::MODERATION_REVIEW,
        ];
    }

    public function viewAny(User $user): bool
    {
        return $this->staffMay($user, 'viewAny');
    }

    public function view(User $user, ModerationScan $scan): bool
    {
        return $this->staffMay($user, 'view');
    }

    public function review(User $user, ModerationScan $scan): bool
    {
        return $this->staffMay($user, 'review');
    }
}

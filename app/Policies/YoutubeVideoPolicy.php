<?php

namespace App\Policies;

use App\Auth\Permissions as P;
use App\Models\User;
use App\Models\YoutubeVideo;

/** YouTube video review (v2.1 #9). */
class YoutubeVideoPolicy extends Policy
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

    public function view(User $user, YoutubeVideo $video): bool
    {
        return $this->staffMay($user, 'view');
    }

    public function review(User $user, YoutubeVideo $video): bool
    {
        return $this->staffMay($user, 'review');
    }
}

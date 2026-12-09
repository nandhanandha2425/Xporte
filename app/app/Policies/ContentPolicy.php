<?php

namespace App\Policies;

use App\Auth\Permissions as P;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** Website content: banners, CMS pages, FAQs and announcements (registered for each model in AppServiceProvider). */
class ContentPolicy extends Policy
{
    public static function staffAbilities(): array
    {
        return [
            'viewAny' => P::CONTENT_VIEW,
            'view' => P::CONTENT_VIEW,
            'create' => P::CONTENT_MANAGE,
            'update' => P::CONTENT_MANAGE,
            'delete' => P::CONTENT_MANAGE,
        ];
    }

    public function viewAny(User $user): bool
    {
        return $this->staffMay($user, 'viewAny');
    }

    public function view(User $user, Model $content): bool
    {
        return $this->staffMay($user, 'view');
    }

    public function create(User $user): bool
    {
        return $this->staffMay($user, 'create');
    }

    public function update(User $user, Model $content): bool
    {
        return $this->staffMay($user, 'update');
    }

    public function delete(User $user, Model $content): bool
    {
        return $this->staffMay($user, 'delete');
    }
}

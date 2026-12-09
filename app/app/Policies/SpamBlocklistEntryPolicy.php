<?php

namespace App\Policies;

use App\Auth\Permissions as P;
use App\Models\SpamBlocklistEntry;
use App\Models\User;

/** The spam blocklist. */
class SpamBlocklistEntryPolicy extends Policy
{
    public static function staffAbilities(): array
    {
        return [
            'viewAny' => P::SPAM_VIEW,
            'view' => P::SPAM_VIEW,
            'create' => P::SPAM_MANAGE,
            'update' => P::SPAM_MANAGE,
            'delete' => P::SPAM_MANAGE,
        ];
    }

    public function viewAny(User $user): bool
    {
        return $this->staffMay($user, 'viewAny');
    }

    public function view(User $user, SpamBlocklistEntry $entry): bool
    {
        return $this->staffMay($user, 'view');
    }

    public function create(User $user): bool
    {
        return $this->staffMay($user, 'create');
    }

    public function update(User $user, SpamBlocklistEntry $entry): bool
    {
        return $this->staffMay($user, 'update');
    }

    public function delete(User $user, SpamBlocklistEntry $entry): bool
    {
        return $this->staffMay($user, 'delete');
    }
}

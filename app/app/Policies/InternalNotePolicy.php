<?php

namespace App\Policies;

use App\Auth\Permissions as P;
use App\Models\InternalNote;
use App\Models\User;

/** Internal notes: staff-only (QT-09). Authors edit and delete their own notes. */
class InternalNotePolicy extends Policy
{
    public static function staffAbilities(): array
    {
        return [
            'viewAny' => P::NOTES_VIEW,
            'view' => P::NOTES_VIEW,
            'create' => P::NOTES_CREATE,
            'update' => P::NOTES_CREATE,
            'delete' => P::NOTES_CREATE,
        ];
    }

    public function viewAny(User $user): bool
    {
        return $this->staffMay($user, 'viewAny');
    }

    public function view(User $user, InternalNote $note): bool
    {
        return $this->staffMay($user, 'view');
    }

    public function create(User $user): bool
    {
        return $this->staffMay($user, 'create');
    }

    public function update(User $user, InternalNote $note): bool
    {
        return $this->staffMay($user, 'update') && $note->author_id === $user->id;
    }

    public function delete(User $user, InternalNote $note): bool
    {
        return $this->staffMay($user, 'delete') && $note->author_id === $user->id;
    }
}

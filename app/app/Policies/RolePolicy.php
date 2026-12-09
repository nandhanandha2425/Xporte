<?php

namespace App\Policies;

use App\Auth\Permissions as P;
use App\Models\Role;
use App\Models\User;

/** Staff roles and their permissions. */
class RolePolicy extends Policy
{
    public static function staffAbilities(): array
    {
        return [
            'viewAny' => P::ROLES_MANAGE,
            'view' => P::ROLES_MANAGE,
            'create' => P::ROLES_MANAGE,
            'update' => P::ROLES_MANAGE,
            'delete' => P::ROLES_MANAGE,
        ];
    }

    public function viewAny(User $user): bool
    {
        return $this->staffMay($user, 'viewAny');
    }

    public function view(User $user, Role $role): bool
    {
        return $this->staffMay($user, 'view');
    }

    public function create(User $user): bool
    {
        return $this->staffMay($user, 'create');
    }

    public function update(User $user, Role $role): bool
    {
        return $this->staffMay($user, 'update');
    }

    public function delete(User $user, Role $role): bool
    {
        return $this->staffMay($user, 'delete');
    }
}

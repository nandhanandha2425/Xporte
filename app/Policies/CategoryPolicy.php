<?php

namespace App\Policies;

use App\Auth\Permissions as P;
use App\Models\Category;
use App\Models\User;

class CategoryPolicy extends Policy
{
    public static function staffAbilities(): array
    {
        return [
            'viewAny' => P::CATEGORIES_VIEW,
            'view' => P::CATEGORIES_VIEW,
            'create' => P::CATEGORIES_MANAGE,
            'update' => P::CATEGORIES_MANAGE,
            'delete' => P::CATEGORIES_MANAGE,
        ];
    }

    public function viewAny(User $user): bool
    {
        return $this->staffMay($user, 'viewAny');
    }

    public function view(User $user, Category $category): bool
    {
        return $this->staffMay($user, 'view');
    }

    public function create(User $user): bool
    {
        return $this->staffMay($user, 'create');
    }

    public function update(User $user, Category $category): bool
    {
        return $this->staffMay($user, 'update');
    }

    public function delete(User $user, Category $category): bool
    {
        return $this->staffMay($user, 'delete');
    }
}

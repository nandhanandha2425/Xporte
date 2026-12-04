<?php

namespace App\Policies;

use App\Auth\Permissions as P;
use App\Models\MarkupRule;
use App\Models\User;

/** Markup rules are staff-only: vendors never see markup (v2.1 #1). */
class MarkupRulePolicy extends Policy
{
    public static function staffAbilities(): array
    {
        return [
            'viewAny' => P::MARKUP_RULES_VIEW,
            'view' => P::MARKUP_RULES_VIEW,
            'create' => P::MARKUP_RULES_MANAGE,
            'update' => P::MARKUP_RULES_MANAGE,
            'delete' => P::MARKUP_RULES_MANAGE,
        ];
    }

    public function viewAny(User $user): bool
    {
        return $this->staffMay($user, 'viewAny');
    }

    public function view(User $user, MarkupRule $rule): bool
    {
        return $this->staffMay($user, 'view');
    }

    public function create(User $user): bool
    {
        return $this->staffMay($user, 'create');
    }

    public function update(User $user, MarkupRule $rule): bool
    {
        return $this->staffMay($user, 'update');
    }

    public function delete(User $user, MarkupRule $rule): bool
    {
        return $this->staffMay($user, 'delete');
    }
}

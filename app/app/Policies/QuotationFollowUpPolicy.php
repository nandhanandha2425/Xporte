<?php

namespace App\Policies;

use App\Auth\Permissions as P;
use App\Models\QuotationFollowUp;
use App\Models\User;

class QuotationFollowUpPolicy extends Policy
{
    public static function staffAbilities(): array
    {
        return [
            'viewAny' => P::FOLLOW_UPS_MANAGE,
            'view' => P::FOLLOW_UPS_MANAGE,
            'create' => P::FOLLOW_UPS_MANAGE,
            'update' => P::FOLLOW_UPS_MANAGE,
            'delete' => P::FOLLOW_UPS_MANAGE,
        ];
    }

    public function viewAny(User $user): bool
    {
        return $this->staffMay($user, 'viewAny');
    }

    public function view(User $user, QuotationFollowUp $followUp): bool
    {
        return $this->staffMay($user, 'view');
    }

    public function create(User $user): bool
    {
        return $this->staffMay($user, 'create');
    }

    public function update(User $user, QuotationFollowUp $followUp): bool
    {
        return $this->staffMay($user, 'update');
    }

    public function delete(User $user, QuotationFollowUp $followUp): bool
    {
        return $this->staffMay($user, 'delete');
    }
}

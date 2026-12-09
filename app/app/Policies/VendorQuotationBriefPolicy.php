<?php

namespace App\Policies;

use App\Auth\Permissions;
use App\Enums\VendorStatus;
use App\Models\User;
use App\Models\VendorQuotationBrief;

class VendorQuotationBriefPolicy extends Policy
{
    public static function staffAbilities(): array
    {
        return [
            'viewAny' => Permissions::QUOTATIONS_VIEW,
            'view' => Permissions::QUOTATIONS_VIEW,
        ];
    }

    public function viewAny(User $user): bool
    {
        return $this->staffMay($user, 'viewAny')
            || ($user->isVendor() && $user->isActive() && $user->vendor_id !== null
                && $user->vendorStatus() === VendorStatus::Approved);
    }

    public function view(User $user, VendorQuotationBrief $brief): bool
    {
        return $this->staffMay($user, 'view')
            || ($user->isVendor() && $user->isActive() && $user->vendor_id !== null
                && $user->vendorStatus() === VendorStatus::Approved
                && $user->vendor_id === $brief->vendor_id);
    }
}

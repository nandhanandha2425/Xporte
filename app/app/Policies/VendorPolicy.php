<?php

namespace App\Policies;

use App\Auth\Permissions as P;
use App\Models\User;
use App\Models\Vendor;

class VendorPolicy extends Policy
{
    public static function staffAbilities(): array
    {
        return [
            'viewAny' => P::VENDORS_VIEW,
            'view' => P::VENDORS_VIEW,
            'create' => P::VENDORS_CREATE,
            'update' => P::VENDORS_UPDATE,
            'approve' => P::VENDORS_APPROVE,
            'reject' => P::VENDORS_REJECT,
            'suspend' => P::VENDORS_SUSPEND,
            'verify' => P::VENDORS_VERIFY,
            'invite' => P::VENDORS_INVITE,
            'reviewChanges' => P::VENDORS_REVIEW_CHANGES,
            'viewContact' => P::VENDORS_VIEW_CONTACT,
        ];
    }

    public function viewAny(User $user): bool
    {
        return $this->staffMay($user, 'viewAny');
    }

    public function view(User $user, Vendor $vendor): bool
    {
        return $this->staffMay($user, 'view') || $this->ownsVendorRecord($user, $vendor->id);
    }

    public function create(User $user): bool
    {
        return $this->staffMay($user, 'create');
    }

    /** Vendors edit their own profile; public fields then wait for review (§8.1). */
    public function update(User $user, Vendor $vendor): bool
    {
        return $this->staffMay($user, 'update') || $this->ownsVendorRecord($user, $vendor->id);
    }

    public function approve(User $user, Vendor $vendor): bool
    {
        return $this->staffMay($user, 'approve');
    }

    public function reject(User $user, Vendor $vendor): bool
    {
        return $this->staffMay($user, 'reject');
    }

    public function suspend(User $user, Vendor $vendor): bool
    {
        return $this->staffMay($user, 'suspend');
    }

    public function verify(User $user, Vendor $vendor): bool
    {
        return $this->staffMay($user, 'verify');
    }

    public function invite(User $user, Vendor $vendor): bool
    {
        return $this->staffMay($user, 'invite');
    }

    public function reviewChanges(User $user, Vendor $vendor): bool
    {
        return $this->staffMay($user, 'reviewChanges');
    }

    /** "Reveal contact" (AC-07); every use is written to the audit log by the action. */
    public function viewContact(User $user, Vendor $vendor): bool
    {
        return $this->staffMay($user, 'viewContact');
    }

    /** Vendors are suspended, never deleted. */
    public function delete(User $user, Vendor $vendor): bool
    {
        return false;
    }
}

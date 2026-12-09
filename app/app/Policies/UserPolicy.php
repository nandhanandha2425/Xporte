<?php

namespace App\Policies;

use App\Auth\Permissions as P;
use App\Enums\AccountType;
use App\Models\User;

/**
 * Accounts. Customer and staff screens share the User model, so each has its own abilities; the generic view and
 * update abilities pick the permission that matches the account type, and everyone may view and update themself.
 */
class UserPolicy extends Policy
{
    public static function staffAbilities(): array
    {
        return [
            'viewAnyCustomers' => P::CUSTOMERS_VIEW,
            'updateCustomer' => P::CUSTOMERS_UPDATE,
            'suspendCustomer' => P::CUSTOMERS_SUSPEND,
            'viewCustomerContact' => P::CUSTOMERS_VIEW_CONTACT,
            'viewAnyStaff' => P::STAFF_VIEW,
            'manageStaff' => P::STAFF_MANAGE,
        ];
    }

    public function viewAnyCustomers(User $user): bool
    {
        return $this->staffMay($user, 'viewAnyCustomers');
    }

    public function updateCustomer(User $user, User $customer): bool
    {
        return $customer->isCustomer() && $this->staffMay($user, 'updateCustomer');
    }

    public function suspendCustomer(User $user, User $customer): bool
    {
        return $customer->isCustomer() && $this->staffMay($user, 'suspendCustomer');
    }

    /** "Reveal contact" (AC-07); every use is written to the audit log by the action. */
    public function viewCustomerContact(User $user, User $customer): bool
    {
        return $customer->isCustomer() && $this->staffMay($user, 'viewCustomerContact');
    }

    public function viewAnyStaff(User $user): bool
    {
        return $this->staffMay($user, 'viewAnyStaff');
    }

    /** Staff accounts are managed by staff with staff.manage, who may not change their own role or status. */
    public function manageStaff(User $user, User $staff): bool
    {
        return $staff->isStaff() && $staff->isNot($user) && $this->staffMay($user, 'manageStaff');
    }

    public function view(User $user, User $account): bool
    {
        if ($account->is($user)) {
            return true;
        }

        return match ($account->account_type) {
            AccountType::Customer => $user->isStaff() && $user->isActive() && $user->checkPermissionTo(P::CUSTOMERS_VIEW),
            AccountType::Staff => $user->isStaff() && $user->isActive() && $user->checkPermissionTo(P::STAFF_VIEW),
            AccountType::Vendor => $this->ownsVendorRecord($user, $account->vendor_id)
                || ($user->isStaff() && $user->isActive() && $user->checkPermissionTo(P::VENDORS_VIEW)),
        };
    }

    public function update(User $user, User $account): bool
    {
        return $account->is($user) || $this->updateCustomer($user, $account) || $this->manageStaff($user, $account);
    }

    public function delete(User $user, User $account): bool
    {
        return false;
    }
}

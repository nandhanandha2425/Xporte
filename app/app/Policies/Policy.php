<?php

namespace App\Policies;

use App\Enums\VendorStatus;
use App\Models\User;
use LogicException;

/**
 * Base for model policies (docs/plan.md §5 level 2).
 *
 * Each policy lists the staff permission behind every ability in staffAbilities(). Staff are allowed an ability only
 * with that permission (super-admins pass through Gate::before); vendors and customers are allowed only through the
 * ownership rules written in the policy itself. tests/Feature/Access/AdminPermissionTest.php (AC-02) checks every
 * entry of every policy.
 */
abstract class Policy
{
    /** @return array<string, string> ability => permission */
    abstract public static function staffAbilities(): array;

    protected function staffMay(User $user, string $ability): bool
    {
        $permission = static::staffAbilities()[$ability]
            ?? throw new LogicException(static::class." has no permission for the ability {$ability}.");

        return $user->isStaff() && $user->isActive() && $user->checkPermissionTo($permission);
    }

    protected function ownsVendorRecord(User $user, ?int $vendorId): bool
    {
        return $vendorId !== null && $user->isVendor() && $user->isActive() && $user->vendor_id === $vendorId
            && $user->vendorStatus() !== VendorStatus::Suspended;
    }

    protected function ownsCustomerRecord(User $user, ?int $customerId): bool
    {
        return $customerId !== null && $user->isCustomer() && $user->isActive() && $user->id === $customerId;
    }
}

<?php

namespace Tests\Support;

use App\Auth\Roles;
use App\Enums\VendorStatus;
use App\Models\User;
use App\Models\Vendor;

/**
 * Every kind of account the access tests check (AC-01, docs/plan.md §12): guests, each customer state, a vendor in
 * each status and each staff role, plus staff without two-factor sign-in, without a role, or suspended.
 */
final class Personas
{
    /** @var list<string> */
    public const array ALL = [
        'guest',
        'customer', 'customer_unverified', 'customer_guest', 'customer_suspended',
        'vendor_draft', 'vendor_pending', 'vendor_approved', 'vendor_rejected', 'vendor_suspended',
        'staff_super_admin', 'staff_admin', 'staff_sales', 'staff_catalog', 'staff_support',
        'staff_no_role', 'staff_no_mfa', 'staff_suspended',
    ];

    /** The account as a request would load it: read back from the database, with every column. */
    public static function make(string $persona): ?User
    {
        return self::create($persona)?->fresh();
    }

    private static function create(string $persona): ?User
    {
        $vendor = fn (VendorStatus $status) => User::factory()->vendor(Vendor::factory()->status($status)->create())->create();

        return match ($persona) {
            'guest' => null,
            'customer' => User::factory()->create(),
            'customer_unverified' => User::factory()->unverified()->create(),
            'customer_guest' => User::factory()->guest()->create(),
            'customer_suspended' => User::factory()->suspended()->create(),
            'vendor_draft' => $vendor(VendorStatus::Draft),
            'vendor_pending' => $vendor(VendorStatus::Pending),
            'vendor_approved' => $vendor(VendorStatus::Approved),
            'vendor_rejected' => $vendor(VendorStatus::Rejected),
            'vendor_suspended' => $vendor(VendorStatus::Suspended),
            'staff_super_admin' => User::factory()->staff(Roles::SUPER_ADMIN)->create(),
            'staff_admin' => User::factory()->staff(Roles::ADMIN)->create(),
            'staff_sales' => User::factory()->staff(Roles::SALES)->create(),
            'staff_catalog' => User::factory()->staff(Roles::CATALOG)->create(),
            'staff_support' => User::factory()->staff(Roles::SUPPORT)->create(),
            'staff_no_role' => User::factory()->staff(null)->create(),
            'staff_no_mfa' => User::factory()->staff(Roles::ADMIN)->withoutTwoFactor()->create(),
            'staff_suspended' => User::factory()->staff(Roles::ADMIN)->suspended()->create(),
            default => throw new \InvalidArgumentException("Unknown persona {$persona}"),
        };
    }
}

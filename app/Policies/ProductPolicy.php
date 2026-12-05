<?php

namespace App\Policies;

use App\Auth\Permissions as P;
use App\Enums\VendorStatus;
use App\Models\Product;
use App\Models\User;

/** Products. Vendors work on their own products once approved (Phase 3 adds the revision workflow rules). */
class ProductPolicy extends Policy
{
    public static function staffAbilities(): array
    {
        return [
            'viewAny' => P::PRODUCTS_VIEW,
            'view' => P::PRODUCTS_VIEW,
            'create' => P::PRODUCTS_CREATE,
            'update' => P::PRODUCTS_UPDATE,
            'approve' => P::PRODUCTS_APPROVE,
            'reject' => P::PRODUCTS_REJECT,
            'deactivate' => P::PRODUCTS_DEACTIVATE,
            'feature' => P::PRODUCTS_FEATURE,
            'duplicate' => P::PRODUCTS_DUPLICATE,
            'preview' => P::PRODUCTS_PREVIEW,
        ];
    }

    public function viewAny(User $user): bool
    {
        return $this->staffMay($user, 'viewAny') || $this->isApprovedVendor($user);
    }

    public function view(User $user, Product $product): bool
    {
        return $this->staffMay($user, 'view') || $this->ownsVendorRecord($user, $product->vendor_id);
    }

    public function create(User $user): bool
    {
        return $this->staffMay($user, 'create') || $this->isApprovedVendor($user);
    }

    public function update(User $user, Product $product): bool
    {
        return $this->staffMay($user, 'update') || ($this->isApprovedVendor($user) && $this->ownsVendorRecord($user, $product->vendor_id));
    }

    public function approve(User $user, Product $product): bool
    {
        return $this->staffMay($user, 'approve');
    }

    public function reject(User $user, Product $product): bool
    {
        return $this->staffMay($user, 'reject');
    }

    public function deactivate(User $user, Product $product): bool
    {
        return $this->staffMay($user, 'deactivate');
    }

    public function feature(User $user, Product $product): bool
    {
        return $this->staffMay($user, 'feature');
    }

    /** Only the owning vendor or an admin may duplicate a product (§8.2). */
    public function duplicate(User $user, Product $product): bool
    {
        return $this->staffMay($user, 'duplicate') || ($this->isApprovedVendor($user) && $this->ownsVendorRecord($user, $product->vendor_id));
    }

    /** Only the owning vendor or an admin may preview a revision (§8.2). */
    public function preview(User $user, Product $product): bool
    {
        return $this->staffMay($user, 'preview') || ($this->isApprovedVendor($user) && $this->ownsVendorRecord($user, $product->vendor_id));
    }

    /** Products are archived, never deleted. */
    public function delete(User $user, Product $product): bool
    {
        return false;
    }

    private function isApprovedVendor(User $user): bool
    {
        return $user->isVendor() && $user->isActive() && $user->vendorStatus() === VendorStatus::Approved;
    }
}

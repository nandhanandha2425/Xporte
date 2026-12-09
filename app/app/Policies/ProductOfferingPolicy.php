<?php

namespace App\Policies;

use App\Auth\Permissions;
use App\Models\Product;
use App\Models\ProductOffering;
use App\Models\User;

class ProductOfferingPolicy extends Policy
{
    /** @return array<string, string> */
    public static function staffAbilities(): array
    {
        return [
            'viewAny' => Permissions::PRODUCTS_VIEW,
            'view' => Permissions::PRODUCTS_VIEW,
            'update' => Permissions::PRODUCTS_UPDATE,
        ];
    }

    public function viewAny(User $user): bool
    {
        return $this->staffMay($user, 'viewAny') || $user->can('viewAny', Product::class);
    }

    public function view(User $user, ProductOffering $offering): bool
    {
        $product = $offering->revision?->product;

        return $this->staffMay($user, 'view') || ($product instanceof Product && $user->can('view', $product));
    }

    public function update(User $user, ProductOffering $offering): bool
    {
        $product = $offering->revision?->product;

        return $this->staffMay($user, 'update') || ($product instanceof Product && $user->can('update', $product));
    }
}

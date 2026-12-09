<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Which part of the marketplace an account belongs to. One per account (docs/plan.md §3). */
enum AccountType: string implements HasLabel
{
    case Staff = 'staff';
    case Vendor = 'vendor';
    case Customer = 'customer';

    public function getLabel(): string
    {
        return match ($this) {
            self::Staff => 'Staff',
            self::Vendor => 'Vendor',
            self::Customer => 'Customer',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}

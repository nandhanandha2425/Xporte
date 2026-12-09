<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** The two admin-mediated channels. There is no customer-vendor channel (§5). */
enum MessageChannel: string implements HasLabel
{
    case Customer = 'customer';
    case Vendor = 'vendor';

    public function getLabel(): string
    {
        return match ($this) {
            self::Customer => 'Customer ↔ admin',
            self::Vendor => 'Vendor ↔ admin',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}

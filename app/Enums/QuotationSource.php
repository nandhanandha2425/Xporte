<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Where a quotation came from. */
enum QuotationSource: string implements HasLabel
{
    case Guest = 'guest';
    case Customer = 'customer';
    case Admin = 'admin';

    public function getLabel(): string
    {
        return match ($this) {
            self::Guest => 'Website (guest)',
            self::Customer => 'Website (registered)',
            self::Admin => 'Created by admin',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}

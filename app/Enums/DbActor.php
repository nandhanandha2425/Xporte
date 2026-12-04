<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Values of the app.actor PostgreSQL setting that row-level security policies read (v2.1 #7). */
enum DbActor: string implements HasLabel
{
    case System = 'system';
    case Staff = 'staff';
    case Vendor = 'vendor';
    case Customer = 'customer';
    case Public = 'public';

    public function getLabel(): string
    {
        return match ($this) {
            self::System => 'System',
            self::Staff => 'Staff',
            self::Vendor => 'Vendor',
            self::Customer => 'Customer',
            self::Public => 'Public',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}

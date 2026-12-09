<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Who sees an announcement. */
enum AnnouncementAudience: string implements HasLabel
{
    case Storefront = 'storefront';
    case Vendors = 'vendors';
    case All = 'all';

    public function getLabel(): string
    {
        return match ($this) {
            self::Storefront => 'Website visitors',
            self::Vendors => 'Vendors',
            self::All => 'Everyone',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}

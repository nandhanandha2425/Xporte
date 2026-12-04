<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** How a vendor joined. */
enum VendorSource: string implements HasLabel
{
    case SelfRegistered = 'self_registered';
    case AdminCreated = 'admin_created';

    public function getLabel(): string
    {
        return match ($this) {
            self::SelfRegistered => 'Self-registered',
            self::AdminCreated => 'Created by admin',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}

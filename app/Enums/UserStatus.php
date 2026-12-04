<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Whether an account may sign in. */
enum UserStatus: string implements HasLabel
{
    case Active = 'active';
    case Suspended = 'suspended';

    public function getLabel(): string
    {
        return match ($this) {
            self::Active => 'Active',
            self::Suspended => 'Suspended',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}

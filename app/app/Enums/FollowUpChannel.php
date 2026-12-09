<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** How an admin plans to follow up. */
enum FollowUpChannel: string implements HasLabel
{
    case Call = 'call';
    case Email = 'email';
    case Meeting = 'meeting';
    case Other = 'other';

    public function getLabel(): string
    {
        return match ($this) {
            self::Call => 'Call',
            self::Email => 'Email',
            self::Meeting => 'Meeting',
            self::Other => 'Other',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}

<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** How a customisation charge applies. */
enum ChargeBasis: string implements HasLabel
{
    case PerUnit = 'per_unit';
    case PerOrder = 'per_order';

    public function getLabel(): string
    {
        return match ($this) {
            self::PerUnit => 'Per unit',
            self::PerOrder => 'Per order',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}

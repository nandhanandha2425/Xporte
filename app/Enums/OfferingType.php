<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** The three ways a product can be sourced. Each has its own terms and inventory. */
enum OfferingType: string implements HasLabel
{
    case WhiteLabeling = 'white_labeling';
    case PreOrder = 'pre_order';
    case ReadyToShip = 'ready_to_ship';

    public function getLabel(): string
    {
        return match ($this) {
            self::WhiteLabeling => 'White Labeling',
            self::PreOrder => 'Pre-Order',
            self::ReadyToShip => 'Ready to Ship',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}

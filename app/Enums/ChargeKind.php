<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Extra charges on an offer. */
enum ChargeKind: string implements HasLabel
{
    case Shipping = 'shipping';
    case Packaging = 'packaging';
    case Setup = 'setup';
    case Sample = 'sample';
    case Other = 'other';

    public function getLabel(): string
    {
        return match ($this) {
            self::Shipping => 'Shipping',
            self::Packaging => 'Packaging',
            self::Setup => 'Setup',
            self::Sample => 'Sample',
            self::Other => 'Other',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}

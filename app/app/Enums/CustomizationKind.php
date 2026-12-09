<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Customisation options offered with an offering. */
enum CustomizationKind: string implements HasLabel
{
    case Logo = 'logo';
    case Packaging = 'packaging';
    case Label = 'label';
    case Colour = 'colour';
    case Material = 'material';
    case Other = 'other';

    public function getLabel(): string
    {
        return match ($this) {
            self::Logo => 'Logo / branding',
            self::Packaging => 'Packaging',
            self::Label => 'Label',
            self::Colour => 'Colour',
            self::Material => 'Material',
            self::Other => 'Other',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}

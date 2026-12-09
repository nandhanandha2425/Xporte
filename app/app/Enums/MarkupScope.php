<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Which records a markup rule applies to. More specific scopes win (§7). */
enum MarkupScope: string implements HasLabel
{
    case Global = 'global';
    case Category = 'category';
    case Vendor = 'vendor';
    case Product = 'product';

    public function getLabel(): string
    {
        return match ($this) {
            self::Global => 'Global',
            self::Category => 'Category',
            self::Vendor => 'Vendor',
            self::Product => 'Product',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}

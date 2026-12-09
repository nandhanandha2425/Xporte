<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Public stock indicator in the catalog copy. */
enum StockStatus: string implements HasLabel
{
    case InStock = 'in_stock';
    case LowStock = 'low_stock';
    case OutOfStock = 'out_of_stock';
    case MadeToOrder = 'made_to_order';
    case PreOrderOpen = 'preorder_open';
    case PreOrderFull = 'preorder_full';

    public function getLabel(): string
    {
        return match ($this) {
            self::InStock => 'In stock',
            self::LowStock => 'Low stock',
            self::OutOfStock => 'Out of stock',
            self::MadeToOrder => 'Made to order',
            self::PreOrderOpen => 'Pre-order open',
            self::PreOrderFull => 'Pre-order full',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}

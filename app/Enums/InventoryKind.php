<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** What a live inventory row counts. */
enum InventoryKind: string implements HasLabel
{
    case Stock = 'stock';
    case PreOrderCapacity = 'preorder_capacity';
    case ProductionCapacity = 'production_capacity';

    public function getLabel(): string
    {
        return match ($this) {
            self::Stock => 'Stock',
            self::PreOrderCapacity => 'Pre-order capacity',
            self::ProductionCapacity => 'Monthly production capacity',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}

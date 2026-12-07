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

    /** One line for cards and page introductions. */
    public function summary(): string
    {
        return match ($this) {
            self::WhiteLabeling => 'Products made or packaged for your brand.',
            self::PreOrder => 'Reserve quantities ahead of production.',
            self::ReadyToShip => 'In-stock products for quicker dispatch.',
        };
    }

    /** The path of the sourcing-type page: /white-labeling, /pre-order or /ready-to-ship. */
    public function slug(): string
    {
        return str_replace('_', '-', $this->value);
    }

    public static function fromSlug(string $slug): ?self
    {
        return self::tryFrom(str_replace('-', '_', $slug));
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /** @return list<string> */
    public static function slugs(): array
    {
        return array_map(fn (self $type): string => $type->slug(), self::cases());
    }
}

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
            self::WhiteLabeling => 'Custom Manufacturing',
            self::PreOrder => 'Pre-Order',
            self::ReadyToShip => 'Ready to Ship',
        };
    }

    /** One line for cards and page introductions. */
    public function summary(): string
    {
        return match ($this) {
            self::WhiteLabeling => 'Products made to your design, or packaged for your brand.',
            self::PreOrder => 'Reserve quantities ahead of production.',
            self::ReadyToShip => 'In-stock products for quicker dispatch.',
        };
    }

    /**
     * The path of the sourcing-type page: /custom-manufacturing, /pre-order or /ready-to-ship. The stored value stays
     * `white_labeling`, so existing products, quotations and offers are unaffected by the buyer-facing name.
     */
    public function slug(): string
    {
        return $this === self::WhiteLabeling ? 'custom-manufacturing' : str_replace('_', '-', $this->value);
    }

    public static function fromSlug(string $slug): ?self
    {
        foreach (self::cases() as $type) {
            if ($type->slug() === $slug) {
                return $type;
            }
        }

        return null;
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

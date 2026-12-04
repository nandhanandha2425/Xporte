<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Public business type shown on supplier cards. */
enum BusinessType: string implements HasLabel
{
    case Manufacturer = 'manufacturer';
    case Wholesaler = 'wholesaler';
    case Trader = 'trader';
    case Exporter = 'exporter';
    case Distributor = 'distributor';
    case ServiceProvider = 'service_provider';

    public function getLabel(): string
    {
        return match ($this) {
            self::Manufacturer => 'Manufacturer',
            self::Wholesaler => 'Wholesaler',
            self::Trader => 'Trading company',
            self::Exporter => 'Exporter',
            self::Distributor => 'Distributor',
            self::ServiceProvider => 'Service provider',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}

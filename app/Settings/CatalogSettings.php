<?php

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

/** Public catalog display options (v2.1 #1). Edited on the admin Settings page (Phase 2). */
class CatalogSettings extends Settings
{
    /** When off, the website shows "Price on request" instead of indicative customer prices. */
    public bool $show_indicative_prices_publicly;

    /** Round customer unit prices to a positive INR increment, expressed as a decimal. */
    public string $price_rounding_increment;

    /**
     * Indicative exchange rates for showing catalog prices in other currencies: currency code => rupees per one
     * unit of it (for example "USD" => "84.00"). Display only: quotations and offers are always in rupees.
     *
     * @var array<string, string>
     */
    public array $display_rates = [];

    public static function group(): string
    {
        return 'catalog';
    }
}

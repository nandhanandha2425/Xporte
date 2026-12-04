<?php

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

/**
 * The tax profile (v2.1 #3). Nothing about GST is hard-coded: the marketplace's registrations, the state and union
 * territory codes, the GST rate list and the place-of-supply strategy all live here. PlaceOfSupplyResolver (Phase 5)
 * only suggests a treatment from these values; the admin confirms or overrides it per offer. This is not tax advice.
 */
class TaxSettings extends Settings
{
    /** @var list<array{gstin: string, state_code: string, label: string}> */
    public array $registrations;

    /** @var array<int|string, array{name: string, utgst: bool}> GST state code => name and whether UTGST applies */
    public array $states;

    /** @var list<string> GST rates in percent, as decimal strings */
    public array $gst_rates;

    public string $default_gst_rate;

    /** How the suggested place of supply is chosen: 'bill_to_state' or 'ship_to_state'. */
    public string $place_of_supply_strategy;

    /** Catalog and offer prices are shown before GST. */
    public bool $prices_include_gst;

    public static function group(): string
    {
        return 'tax';
    }
}

<?php

namespace App\Support\Storefront;

use Carbon\CarbonInterface;
use Illuminate\Support\Number;
use Illuminate\Support\Str;

/**
 * Display formats for the customer website: rupee amounts and quantities with Indian digit grouping (1,50,000), and
 * order units, which suppliers type freely ("piece", "box", "kg"), in the singular or plural as the quantity needs.
 */
final class Formats
{
    /** Units that are abbreviations or already collective, so they never take a plural "s". */
    private const array INVARIANT_UNITS = [
        'g', 'gm', 'gms', 'kg', 'kgs', 'mg', 'l', 'ml', 'm', 'cm', 'mm', 'km', 'ft', 'in', 'mt', 'lb', 'lbs', 'oz',
        'pc', 'pcs', 'no', 'nos', 'sqft', 'sqm', 'dozen', 'gross', 'each',
    ];

    public static function money(string|int|float $amount): string
    {
        $value = (float) $amount;

        return (string) Number::currency($value, in: 'INR', locale: 'en_IN', precision: fmod($value, 1.0) === 0.0 ? 0 : 2);
    }

    /** "₹132 – ₹185", "₹132", or null when there is no price to show. */
    public static function priceRange(?string $min, ?string $max): ?string
    {
        if ($min === null) {
            return $max === null ? null : self::money($max);
        }

        return $max !== null && (float) $max !== (float) $min ? self::money($min).' – '.self::money($max) : self::money($min);
    }

    public static function number(int $value): string
    {
        return (string) Number::format($value, locale: 'en_IN');
    }

    /** "5 December 2026", in the marketplace's display time zone (IST by default). */
    public static function date(CarbonInterface $date): string
    {
        return $date->copy()->setTimezone((string) config('marketplace.display_timezone'))->format('j F Y');
    }

    /** "1 piece", "1,500 pieces", "250 kg". */
    public static function quantity(int $quantity, string $unit): string
    {
        return self::number($quantity).' '.self::unit($unit, $quantity);
    }

    public static function unit(string $unit, int $quantity = 1): string
    {
        $unit = trim($unit);
        if ($quantity === 1 || $unit === '' || preg_match('/^\p{L}+$/u', $unit) !== 1 || in_array(Str::lower($unit), self::INVARIANT_UNITS, true)) {
            return $unit;
        }

        return Str::plural($unit, $quantity);
    }
}

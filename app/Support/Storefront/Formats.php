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

    /** A catalog price in the visitor's display currency (rupees unless they chose another): "₹132", "$1.57". */
    public static function price(string|int|float $rupees): string
    {
        return app(DisplayCurrency::class)->format((float) $rupees);
    }

    /** "₹132 – ₹185", "₹132", or null when there is no price to show. Shown in the visitor's display currency. */
    public static function priceRange(?string $min, ?string $max): ?string
    {
        if ($min === null) {
            return $max === null ? null : self::price($max);
        }

        return $max !== null && (float) $max !== (float) $min ? self::price($min).' – '.self::price($max) : self::price($min);
    }

    public static function number(int $value): string
    {
        return (string) Number::format($value, locale: 'en_IN');
    }

    /** "India" for "IN", or the code itself when it is not a known country. */
    public static function country(string $code): string
    {
        return \Locale::getDisplayRegion('und_'.strtoupper($code), 'en') ?: strtoupper($code);
    }

    /** The flag emoji for a two-letter country code (decorative; always show the country name beside it). */
    public static function flag(string $code): string
    {
        $code = strtoupper($code);
        if (preg_match('/^[A-Z]{2}$/D', $code) !== 1) {
            return '';
        }

        return mb_chr(0x1F1E6 + ord($code[0]) - 65).mb_chr(0x1F1E6 + ord($code[1]) - 65);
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

<?php

namespace App\Support\Storefront;

use App\Settings\CatalogSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Number;

/**
 * The currency a visitor sees catalog prices in. Rupees are the base currency; admins add indicative rates in the
 * catalog settings, and a visitor's choice is kept in a cookie. Conversion is for display only: filters, quotations,
 * offers and PDFs stay in rupees. Scoped to the request.
 */
final class DisplayCurrency
{
    public const string BASE = 'INR';

    public const string COOKIE = 'currency';

    /** @var array<string, float>|null */
    private ?array $rates = null;

    private ?string $current = null;

    public function __construct(private readonly CatalogSettings $settings, private readonly Request $request) {}

    /** @return array<string, float> rupees per one unit of each extra currency, only valid entries */
    public function rates(): array
    {
        if ($this->rates !== null) {
            return $this->rates;
        }

        $rates = [];
        foreach ($this->settings->display_rates as $code => $rate) {
            if (preg_match('/^[A-Z]{3}$/D', (string) $code) === 1 && $code !== self::BASE && is_numeric($rate) && (float) $rate > 0) {
                $rates[(string) $code] = (float) $rate;
            }
        }
        ksort($rates);

        return $this->rates = $rates;
    }

    /** @return list<string> every currency a visitor can pick, rupees first */
    public function options(): array
    {
        return [self::BASE, ...array_keys($this->rates())];
    }

    public function current(): string
    {
        if ($this->current !== null) {
            return $this->current;
        }

        $chosen = $this->request->cookie(self::COOKIE);

        return $this->current = is_string($chosen) && isset($this->rates()[$chosen]) ? $chosen : self::BASE;
    }

    public function isBase(): bool
    {
        return $this->current() === self::BASE;
    }

    /** A rupee amount shown in the visitor's currency: "$1.57", or "₹132" in rupees. */
    public function format(float $rupees): string
    {
        $code = $this->current();
        if ($code === self::BASE) {
            return (string) Number::currency($rupees, in: 'INR', locale: 'en_IN', precision: fmod($rupees, 1.0) === 0.0 ? 0 : 2);
        }

        $value = $rupees / $this->rates()[$code];

        return (string) Number::currency($value, in: $code, locale: 'en', precision: $value >= 100 ? 0 : 2);
    }
}

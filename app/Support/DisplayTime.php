<?php

declare(strict_types=1);

namespace App\Support;

use Carbon\CarbonInterface;

/**
 * Timestamps are stored in UTC; people see them in the marketplace display time zone (IST by default).
 */
final class DisplayTime
{
    public const string DEFAULT_FORMAT = 'd M Y, h:i A';

    public static function zone(): string
    {
        return (string) config('marketplace.display_timezone', 'Asia/Kolkata');
    }

    /**
     * A copy of the moment in the display time zone; the original instance is left untouched.
     */
    public static function inDisplayZone(CarbonInterface $moment): CarbonInterface
    {
        return $moment->copy()->setTimezone(self::zone());
    }

    public static function format(CarbonInterface $moment, string $format = self::DEFAULT_FORMAT): string
    {
        return self::inDisplayZone($moment)->format($format);
    }
}

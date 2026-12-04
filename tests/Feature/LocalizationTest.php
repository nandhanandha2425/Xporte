<?php

use App\Support\DisplayTime;
use Illuminate\Support\Carbon;
use Illuminate\Support\Number;

it('stores times in UTC and shows them in India Standard Time', function () {
    expect(config('app.timezone'))->toBe('UTC')
        ->and(date_default_timezone_get())->toBe('UTC')
        ->and(DisplayTime::zone())->toBe('Asia/Kolkata');

    $stored = Carbon::parse('2026-01-31 20:00:00', 'UTC');

    expect(DisplayTime::format($stored))->toBe('01 Feb 2026, 01:30 AM')
        ->and(DisplayTime::inDisplayZone($stored)->utcOffset())->toBe(330)
        ->and($stored->getTimezone()->getName())->toBe('UTC');
});

it('formats money as Indian rupees with Indian digit grouping', function () {
    expect(config('app.locale'))->toBe('en_IN')
        ->and(Number::defaultCurrency())->toBe('INR')
        ->and(Number::currency(1234567.5))->toBe('₹12,34,567.50')
        ->and(Number::format(10000000))->toBe('1,00,00,000');
});

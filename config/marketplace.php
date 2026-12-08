<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Display time zone
    |--------------------------------------------------------------------------
    |
    | Every timestamp is stored in UTC (config/app.php). People see times in
    | this zone; India Standard Time by default.
    |
    */

    'display_timezone' => env('APP_DISPLAY_TIMEZONE', 'Asia/Kolkata'),

    /*
    |--------------------------------------------------------------------------
    | Currency
    |--------------------------------------------------------------------------
    |
    | ISO 4217 code for every amount in the marketplace. Amounts are formatted
    | for the application locale (APP_LOCALE, en_IN by default), which gives
    | Indian digit grouping such as ₹12,34,567.50.
    |
    */

    'currency' => env('APP_CURRENCY', 'INR'),

    'clamav' => [
        'host' => env('CLAMAV_HOST', 'clamav'),
        'port' => (int) env('CLAMAV_PORT', 3310),
    ],

    'youtube_key' => env('YOUTUBE_API_KEY'),

    'turnstile' => [
        'site_key' => env('TURNSTILE_SITE_KEY'),
        'secret' => env('TURNSTILE_SECRET_KEY'),
        'hostname' => env('TURNSTILE_HOSTNAME'),
    ],

    'auth' => [
        'require_admin_mfa' => (bool) env('APP_REQUIRE_ADMIN_MFA', true),
        'require_email_verification' => (bool) env('APP_REQUIRE_EMAIL_VERIFICATION', true),
    ],

];

<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Allow the demo catalog seeder in production
    |--------------------------------------------------------------------------
    |
    | Only the free Render preview sets SEED_DEMO=1 (render.yaml). The demo accounts have no passwords, but the
    | seeder still refuses to run in production unless this is switched on explicitly.
    |
    */

    'allow_demo_seed' => (bool) env('SEED_DEMO', false),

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

    /*
    |--------------------------------------------------------------------------
    | Upload moderation profile
    |--------------------------------------------------------------------------
    |
    | `container` runs the full pipeline: ClamAV, Tesseract OCR, zbar, qpdf, poppler and a LibreOffice sidecar.
    | That needs long-lived processes and binary execution, so it is only available on the Docker deployment.
    |
    | `shared` is for Hostinger shared hosting, where none of those exist. Uploads are then restricted to images,
    | which are still re-encoded through GD (stripping EXIF and any embedded payload), still quarantined, still
    | checked for contact details in every text field, and still require staff approval before publication.
    |
    | A format we cannot scan is refused rather than accepted unverified.
    |
    */

    'uploads' => [
        'profile' => env('UPLOAD_MODERATION_PROFILE', 'container'),
        'shared_allowed_types' => ['jpg', 'png', 'webp'],
    ],

    'youtube_key' => env('YOUTUBE_API_KEY'),

    // International number for the marketplace team's public WhatsApp inbox.
    'support_whatsapp' => env('MARKETPLACE_SUPPORT_WHATSAPP'),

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

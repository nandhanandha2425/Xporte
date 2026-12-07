<?php

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

class SecuritySettings extends Settings
{
    public int $otp_ttl_minutes;

    public int $otp_attempts;

    public int $otp_resend_seconds;

    public int $otp_sends;

    public int $otp_send_window_seconds;

    public int $quote_ip_limit_per_hour;

    public int $quote_email_limit_per_hour;

    public int $quote_phone_limit_per_hour;

    public int $quote_product_limit_per_hour;

    public static function group(): string
    {
        return 'security';
    }
}

<?php

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

/** Marketplace identity used on the website, in emails and on quotation PDFs (docs/plan.md §7, §9.1). */
class GeneralSettings extends Settings
{
    public string $site_name;

    public ?string $legal_name;

    public ?string $support_email;

    public ?string $support_phone;

    public ?string $address_line1;

    public ?string $address_line2;

    public ?string $city;

    public ?string $state_code;

    public ?string $pincode;

    public static function group(): string
    {
        return 'general';
    }
}

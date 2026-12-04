<?php

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

/** Defaults for the quotation workflow (docs/plan.md §8.3, §8.5, v2.1 #5). Used from Phase 5. */
class QuotationSettings extends Settings
{
    public int $offer_validity_days;

    public int $vendor_response_hours;

    public int $vendor_reminder_hours;

    public int $offer_expiry_reminder_days;

    public int $unverified_retention_hours;

    public int $duplicate_window_minutes;

    public int $ip_hash_retention_days;

    public int $tracking_link_days;

    public string $standard_terms;

    public static function group(): string
    {
        return 'quotations';
    }
}

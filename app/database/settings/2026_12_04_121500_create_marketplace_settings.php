<?php

use App\Support\Tax\IndianStates;
use Spatie\LaravelSettings\Migrations\SettingsMigration;

/** Initial settings (docs/plan.md §13 assumptions). Admins change them on the Settings page. */
return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('general.site_name', 'Marketplace');
        $this->migrator->add('general.legal_name', null);
        $this->migrator->add('general.support_email', null);
        $this->migrator->add('general.support_phone', null);
        $this->migrator->add('general.address_line1', null);
        $this->migrator->add('general.address_line2', null);
        $this->migrator->add('general.city', null);
        $this->migrator->add('general.state_code', null);
        $this->migrator->add('general.pincode', null);

        $this->migrator->add('catalog.show_indicative_prices_publicly', true);

        $this->migrator->add('tax.registrations', []);
        $this->migrator->add('tax.states', IndianStates::all());
        $this->migrator->add('tax.gst_rates', ['0', '5', '18', '40']);
        $this->migrator->add('tax.default_gst_rate', '18');
        $this->migrator->add('tax.place_of_supply_strategy', 'bill_to_state');
        $this->migrator->add('tax.prices_include_gst', false);

        $this->migrator->add('quotations.offer_validity_days', 15);
        $this->migrator->add('quotations.vendor_response_hours', 48);
        $this->migrator->add('quotations.vendor_reminder_hours', 12);
        $this->migrator->add('quotations.offer_expiry_reminder_days', 2);
        $this->migrator->add('quotations.unverified_retention_hours', 24);
        $this->migrator->add('quotations.duplicate_window_minutes', 15);
        $this->migrator->add('quotations.ip_hash_retention_days', 90);
        $this->migrator->add('quotations.tracking_link_days', 30);
        $this->migrator->add('quotations.standard_terms', implode("\n", [
            'Prices are in Indian rupees and exclude GST unless stated.',
            'Delivery timelines start after the order is confirmed in writing.',
            'This quotation is valid until the date shown.',
        ]));
    }
};

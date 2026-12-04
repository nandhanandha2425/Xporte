<?php

namespace App\Filament\Admin\Pages;

use App\Settings\QuotationSettings;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class ManageQuotationSettings extends MarketplaceSettingsPage
{
    protected static string $settings = QuotationSettings::class;

    protected static ?string $slug = 'settings/quotations';

    protected static ?string $title = 'Quotation defaults';

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('offer_validity_days')->integer()->minValue(1)->maxValue(365)->required(),
            TextInput::make('vendor_response_hours')->integer()->minValue(1)->maxValue(720)->required(),
            TextInput::make('vendor_reminder_hours')->integer()->minValue(1)->maxValue(720)->required(),
            TextInput::make('offer_expiry_reminder_days')->integer()->minValue(1)->maxValue(365)->required(),
            TextInput::make('unverified_retention_hours')->integer()->minValue(1)->maxValue(168)->required(),
            TextInput::make('duplicate_window_minutes')->integer()->minValue(1)->maxValue(1440)->required(),
            TextInput::make('ip_hash_retention_days')->integer()->minValue(1)->maxValue(365)->required(),
            TextInput::make('tracking_link_days')->integer()->minValue(1)->maxValue(30)->required(),
            Textarea::make('standard_terms')->maxLength(16000)->required()->columnSpanFull(),
        ]);
    }
}

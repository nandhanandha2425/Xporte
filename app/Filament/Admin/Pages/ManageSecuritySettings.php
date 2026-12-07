<?php

namespace App\Filament\Admin\Pages;

use App\Settings\SecuritySettings;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ManageSecuritySettings extends MarketplaceSettingsPage
{
    protected static string $settings = SecuritySettings::class;

    protected static ?string $slug = 'settings/security';

    protected static ?string $title = 'Email codes and spam limits';

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Email verification codes')->columns(2)->schema([
                TextInput::make('otp_ttl_minutes')->label('Code validity in minutes')->integer()->minValue(1)->maxValue(10)->required(),
                TextInput::make('otp_attempts')->label('Attempts per code')->integer()->minValue(1)->maxValue(5)->required(),
                TextInput::make('otp_resend_seconds')->label('Seconds before resending')->integer()->minValue(60)->maxValue(900)->required(),
                TextInput::make('otp_sends')->label('Maximum sends per window')->integer()->minValue(1)->maxValue(3)->required(),
                TextInput::make('otp_send_window_seconds')->label('Send window in seconds')->integer()->minValue(900)->maxValue(3600)->required(),
            ]),
            Section::make('Quotation submissions')->columns(2)->schema([
                TextInput::make('quote_ip_limit_per_hour')->label('Per IP address per hour')->integer()->minValue(1)->maxValue(100)->required(),
                TextInput::make('quote_email_limit_per_hour')->label('Per email address per hour')->integer()->minValue(1)->maxValue(100)->required(),
                TextInput::make('quote_phone_limit_per_hour')->label('Per phone number per hour')->integer()->minValue(1)->maxValue(100)->required(),
                TextInput::make('quote_product_limit_per_hour')->label('Per buyer and product per hour')->integer()->minValue(1)->maxValue(100)->required(),
            ]),
        ]);
    }
}

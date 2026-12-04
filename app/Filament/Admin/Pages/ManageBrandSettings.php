<?php

namespace App\Filament\Admin\Pages;

use App\Settings\GeneralSettings;
use App\Support\Tax\IndianStates;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class ManageBrandSettings extends MarketplaceSettingsPage
{
    protected static string $settings = GeneralSettings::class;

    protected static ?string $slug = 'settings/brand';

    protected static ?string $title = 'Marketplace branding';

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('site_name')->required()->maxLength(120),
            TextInput::make('legal_name')->maxLength(180),
            TextInput::make('support_email')->email()->maxLength(255),
            TextInput::make('support_phone')->tel()->maxLength(20),
            TextInput::make('address_line1')->label('Address line 1')->maxLength(255),
            TextInput::make('address_line2')->label('Address line 2')->maxLength(255),
            TextInput::make('city')->maxLength(80),
            Select::make('state_code')->options(IndianStates::options()),
            TextInput::make('pincode')->label('PIN code')->regex('/^[1-9][0-9]{5}$/'),
        ]);
    }
}

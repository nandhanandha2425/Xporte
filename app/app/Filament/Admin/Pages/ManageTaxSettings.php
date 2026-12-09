<?php

namespace App\Filament\Admin\Pages;

use App\Settings\TaxSettings;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Validation\ValidationException;

class ManageTaxSettings extends MarketplaceSettingsPage
{
    protected static string $settings = TaxSettings::class;

    protected static ?string $slug = 'settings/tax';

    protected static ?string $title = 'Tax profile';

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('place_of_supply_strategy')->label('Default place of supply suggestion')->options([
                'bill_to_state' => 'Registered bill-to state',
                'ship_to_state' => 'Ship-to state',
            ])->required()->helperText('The offer author confirms the treatment for each offer. This is not tax advice.'),
            Toggle::make('prices_include_gst')->label('Amounts configured inclusive of GST'),
            Repeater::make('gst_rates')->label('GST rates')->simple(
                TextInput::make('rate')->numeric()->minValue(0)->maxValue(100)->rule('decimal:0,2')->suffix('%')->required(),
            )->minItems(1)->live(),
            Select::make('default_gst_rate')->label('Default GST rate')->options(function (Get $get): array {
                $options = [];
                foreach ((array) $get('gst_rates') as $rate) {
                    if (is_numeric($rate)) {
                        $options[(string) $rate] = $rate.'%';
                    }
                }

                return $options;
            })->required(),
            Repeater::make('registrations')->label('Marketplace GST registrations')->schema([
                TextInput::make('label')->required()->maxLength(100),
                TextInput::make('gstin')->label('GSTIN')->required()->regex('/^[0-9]{2}[A-Z0-9]{13}$/'),
                TextInput::make('state_code')->required()->regex('/^\d{2}$/'),
            ])->columns(3),
            Repeater::make('states')->label('State and union territory codes')->schema([
                TextInput::make('code')->required()->regex('/^\d{2}$/')->distinct(),
                TextInput::make('name')->required()->maxLength(100),
                Toggle::make('utgst')->label('Apply UTGST for local supplies'),
            ])->columns(3)->minItems(1),
        ]);
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $states = [];
        foreach ($data['states'] as $code => $state) {
            $states[] = ['code' => (string) $code, ...$state];
        }
        $data['states'] = $states;

        return $data;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $states = [];
        foreach ($data['states'] as $state) {
            $states[$state['code']] = ['name' => $state['name'], 'utgst' => (bool) $state['utgst']];
        }
        foreach ($data['registrations'] as $registration) {
            if (! isset($states[$registration['state_code']]) || ! str_starts_with($registration['gstin'], $registration['state_code'])) {
                throw ValidationException::withMessages(['data.registrations' => 'Every GSTIN must match one of the configured registration states.']);
            }
        }
        $data['states'] = $states;
        $data['gst_rates'] = array_values(array_unique(array_map('strval', $data['gst_rates'])));

        return $data;
    }
}

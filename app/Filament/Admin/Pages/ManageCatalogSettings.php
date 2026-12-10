<?php

namespace App\Filament\Admin\Pages;

use App\Jobs\RecalculateCatalogPrices;
use App\Settings\CatalogSettings;
use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class ManageCatalogSettings extends MarketplaceSettingsPage
{
    protected static string $settings = CatalogSettings::class;

    protected static ?string $slug = 'settings/catalog';

    protected static ?string $title = 'Catalog settings';

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Toggle::make('show_indicative_prices_publicly')->label('Show indicative prices publicly'),
            TextInput::make('price_rounding_increment')
                ->label('Round customer unit prices to the nearest')
                ->prefix('₹')->numeric()->minValue(0.01)->maxValue(100)->rule('decimal:0,2')
                ->required(),
            KeyValue::make('display_rates')
                ->label('Display currencies')
                ->helperText('Lets visitors see catalog prices in other currencies. Enter each currency code (such as USD) and how many rupees one unit is worth. These are indicative rates for display only; quotations and offers stay in rupees. Leave empty to show rupees only.')
                ->keyLabel('Currency code')
                ->valueLabel('Rupees per 1 unit')
                ->addActionLabel('Add currency')
                ->rules([fn (): \Closure => function (string $attribute, mixed $value, \Closure $fail): void {
                    foreach ((array) $value as $code => $rate) {
                        if (preg_match('/^[A-Z]{3}$/D', (string) $code) !== 1 || $code === 'INR') {
                            $fail('Currency codes are three capital letters, such as USD. INR is the base currency.');
                        } elseif (! is_numeric($rate) || (float) $rate <= 0 || (float) $rate > 100000) {
                            $fail("The rate for {$code} must be a positive number of rupees.");
                        }
                    }
                }])
                ->columnSpanFull(),
        ]);
    }

    protected function afterSave(): void
    {
        RecalculateCatalogPrices::dispatch();
    }
}

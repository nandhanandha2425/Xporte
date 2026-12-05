<?php

namespace App\Filament\Admin\Pages;

use App\Jobs\RecalculateCatalogPrices;
use App\Settings\CatalogSettings;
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
        ]);
    }

    protected function afterSave(): void
    {
        RecalculateCatalogPrices::dispatch();
    }
}

<?php

namespace App\Filament\Admin\Resources;

use App\Enums\MarkupScope;
use App\Enums\OfferingType;
use App\Filament\Admin\Resources\MarkupRuleResource\Pages\ListMarkupRules;
use App\Jobs\RecalculateCatalogPrices;
use App\Models\Category;
use App\Models\MarkupRule;
use App\Models\Product;
use App\Models\Vendor;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class MarkupRuleResource extends Resource
{
    protected static ?string $model = MarkupRule::class;

    protected static ?string $slug = 'markup-rules';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('scope')->options(MarkupScope::class)->default(MarkupScope::Global->value)->required()->live(),
            Select::make('offering_type')->options(OfferingType::class)->placeholder('Every offering type'),
            Select::make('category_id')->options(fn () => Category::query()->orderBy('name')->pluck('name', 'id'))
                ->searchable()->required()->visible(fn (Get $get): bool => $get('scope') === MarkupScope::Category->value),
            Select::make('vendor_id')->options(fn () => Vendor::query()->orderBy('company_name')->pluck('company_name', 'id'))
                ->searchable()->required()->visible(fn (Get $get): bool => $get('scope') === MarkupScope::Vendor->value),
            Select::make('product_id')->options(fn () => Product::query()->orderBy('slug')->pluck('slug', 'id'))
                ->searchable()->required()->visible(fn (Get $get): bool => $get('scope') === MarkupScope::Product->value),
            TextInput::make('percent')->numeric()->minValue(0)->maxValue(1000)->rule('decimal:0,4')->suffix('%')->default(0)->required(),
            TextInput::make('fixed_amount')->numeric()->minValue(0)->maxValue(999999999999.99)->rule('decimal:0,2')->prefix('₹')->default(0)->required(),
            DateTimePicker::make('starts_at'),
            DateTimePicker::make('ends_at')->after('starts_at'),
            Toggle::make('is_active')->default(true),
            Textarea::make('notes')->maxLength(2000)->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('scope')->badge(),
            TextColumn::make('offering_type')->placeholder('Any'),
            TextColumn::make('percent')->suffix('%'),
            TextColumn::make('fixed_amount')->money('INR'),
            IconColumn::make('is_active')->boolean(),
            TextColumn::make('starts_at')->dateTime()->placeholder('Immediately'),
            TextColumn::make('ends_at')->dateTime()->placeholder('No expiry'),
        ])->recordActions([
            EditAction::make()->mutateDataUsing(self::normaliseTarget(...))->after(fn () => RecalculateCatalogPrices::dispatch()->afterCommit()),
            DeleteAction::make()->after(fn () => RecalculateCatalogPrices::dispatch()->afterCommit()),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListMarkupRules::route('/')];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function normaliseTarget(array $data): array
    {
        foreach (['category', 'vendor', 'product'] as $scope) {
            if ($data['scope'] !== $scope) {
                $data[$scope.'_id'] = null;
            }
        }

        return $data;
    }
}

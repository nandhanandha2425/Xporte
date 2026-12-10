<?php

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Resources\CategoryResource\Pages\ListCategories;
use App\Models\Category;
use App\Settings\TaxSettings;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class CategoryResource extends Resource
{
    protected static ?string $model = Category::class;

    protected static ?string $slug = 'categories';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->required()->maxLength(160),
            TextInput::make('slug')->required()->maxLength(140)->regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/')->unique(ignoreRecord: true),
            Select::make('parent_id')->label('Parent category')->searchable()
                ->options(fn (?Category $record) => Category::query()->whereNull('parent_id')
                    ->when($record !== null, fn ($query) => $query->whereKeyNot($record?->id))
                    ->orderBy('name')->pluck('name', 'id'))
                ->disabled(fn (?Category $record): bool => $record !== null && $record->children()->exists()),
            Select::make('default_gst_rate')->label('Default GST rate')
                ->options(fn (): array => array_combine(app(TaxSettings::class)->gst_rates, app(TaxSettings::class)->gst_rates)),
            TextInput::make('default_hsn_code')->label('Default HSN code')->regex('/^\d{4,8}$/'),
            Textarea::make('description')->maxLength(4000)->columnSpanFull(),
            Repeater::make('filter_attributes')
                ->label('Buyer filters (top-level categories)')
                ->helperText('Filters shown on this category and its subcategories, such as Material or Fit. Suppliers fill them in as specifications with the same name, e.g. "Material: Cotton, Linen"; buyers then filter by the options you list.')
                ->schema([
                    TextInput::make('label')->label('Filter name')->required()->maxLength(40)->distinct(),
                    TagsInput::make('options')->label('Options')->required()->placeholder('Add an option and press Enter'),
                ])
                ->columns(2)
                ->maxItems(10)
                ->defaultItems(0)
                ->addActionLabel('Add filter')
                ->itemLabel(fn (array $state): ?string => $state['label'] ?? null)
                ->collapsible()
                ->columnSpanFull(),
            TextInput::make('sort_order')->integer()->minValue(0)->default(0),
            Toggle::make('is_active')->default(true),
            Toggle::make('is_featured'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('sort_order')->columns([
            TextColumn::make('name')->searchable()->sortable(),
            TextColumn::make('parent.name')->label('Parent category')->placeholder('Top level'),
            TextColumn::make('default_gst_rate')->label('GST')->suffix('%')->placeholder('Default'),
            TextColumn::make('default_hsn_code')->label('HSN')->placeholder('Unspecified'),
            IconColumn::make('is_active')->boolean(),
        ])->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ListCategories::route('/')];
    }
}

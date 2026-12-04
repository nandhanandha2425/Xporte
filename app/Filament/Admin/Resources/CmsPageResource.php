<?php

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Resources\CmsPageResource\Pages\ListCmsPages;
use App\Models\CmsPage;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Str;

class CmsPageResource extends Resource
{
    protected static ?string $model = CmsPage::class;

    protected static ?string $slug = 'pages';

    protected static ?string $navigationLabel = 'Content pages';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('title')->required()->maxLength(200),
            TextInput::make('slug')->required()->maxLength(140)->regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/')->unique(ignoreRecord: true),
            RichEditor::make('body')->toolbarButtons(['bold', 'italic', 'link', 'bulletList', 'orderedList', 'h2', 'h3'])->required()
                ->dehydrateStateUsing(fn (string $state): string => Str::sanitizeHtml($state))->columnSpanFull(),
            TextInput::make('seo_title')->maxLength(160),
            TextInput::make('seo_description')->maxLength(320),
            Toggle::make('is_published'),
            DateTimePicker::make('published_at'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('title')->searchable(),
            TextColumn::make('slug'),
            IconColumn::make('is_published')->boolean(),
            TextColumn::make('published_at')->dateTime(),
        ])->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ListCmsPages::route('/')];
    }
}

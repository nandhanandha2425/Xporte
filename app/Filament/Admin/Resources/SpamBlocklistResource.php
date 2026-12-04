<?php

namespace App\Filament\Admin\Resources;

use App\Enums\BlocklistKind;
use App\Filament\Admin\Resources\SpamBlocklistResource\Pages\ListBlocklist;
use App\Models\SpamBlocklistEntry;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class SpamBlocklistResource extends Resource
{
    protected static ?string $model = SpamBlocklistEntry::class;

    protected static ?string $slug = 'blocklist';

    protected static ?string $navigationLabel = 'Spam blocklist';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('kind')->options(BlocklistKind::class)->required(),
            TextInput::make('value')->required()->maxLength(255),
            TextInput::make('reason')->required()->maxLength(500),
            DateTimePicker::make('expires_at')->after('now'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('kind')->badge(),
            TextColumn::make('value')->limit(32),
            TextColumn::make('reason')->limit(60),
            TextColumn::make('expires_at')->dateTime()->placeholder('No expiry'),
        ])->recordActions([DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ListBlocklist::route('/')];
    }
}

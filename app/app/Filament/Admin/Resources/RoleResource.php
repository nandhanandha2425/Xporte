<?php

namespace App\Filament\Admin\Resources;

use App\Auth\Roles;
use App\Filament\Admin\Resources\RoleResource\Pages\ListRoles;
use App\Models\Role;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;

class RoleResource extends Resource
{
    protected static ?string $model = Role::class;

    protected static ?string $slug = 'roles';

    public static function getEditAuthorizationResponse(Model $record): Response
    {
        if ($record instanceof Role && $record->name === Roles::SUPER_ADMIN) {
            return Response::deny('The super administrator role cannot be edited.');
        }

        return parent::getEditAuthorizationResponse($record);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->required()->maxLength(100)->regex('/^[a-z][a-z0-9_]*$/')
                ->unique(ignoreRecord: true)->disabled(fn (?Role $record): bool => $record !== null && isset(Roles::labels()[$record->name])),
            CheckboxList::make('permissions')->relationship('permissions', 'name')->searchable()->columns(2)->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->searchable(),
            TextColumn::make('permissions_count')->counts('permissions')->label('Permissions'),
        ])->recordActions([
            EditAction::make()->visible(fn (Role $record): bool => $record->name !== Roles::SUPER_ADMIN),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListRoles::route('/')];
    }
}

<?php

namespace App\Filament\Admin\Resources;

use App\Domain\Accounts\RevealContact;
use App\Enums\AccountType;
use App\Enums\UserStatus;
use App\Filament\Admin\Resources\CustomerResource\Pages\ListCustomers;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

class CustomerResource extends Resource
{
    protected static ?string $model = User::class;

    protected static ?string $modelLabel = 'customer';

    protected static ?string $slug = 'customers';

    /** @return Builder<User> */
    public static function getEloquentQuery(): Builder
    {
        return User::query()->where('account_type', AccountType::Customer);
    }

    public static function getViewAnyAuthorizationResponse(): Response
    {
        return Gate::inspect('viewAnyCustomers', User::class);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->searchable()->sortable(),
            TextColumn::make('status')->badge(),
            IconColumn::make('is_guest')->label('Guest account')->boolean(),
            TextColumn::make('email_verified_at')->label('Email verified')->dateTime()->placeholder('Awaiting verification'),
        ])->recordActions([
            Action::make('reveal')
                ->label('Reveal contact')
                ->authorize('viewCustomerContact')
                ->modalHeading('Buyer contact details')
                ->modalSubmitAction(false)
                ->modalContent(function (User $record) {
                    $staff = auth()->user();
                    abort_unless($staff instanceof User && $staff->isStaff(), 403);

                    return view('filament.admin.contact', ['details' => app(RevealContact::class)->customer($staff, $record)]);
                }),
            Action::make('editName')
                ->label('Edit name')
                ->authorize('updateCustomer')
                ->fillForm(fn (User $record): array => ['name' => $record->name])
                ->schema([TextInput::make('name')->required()->maxLength(120)])
                ->action(function (User $record, array $data): void {
                    Gate::authorize('updateCustomer', $record);
                    $record->update(['name' => $data['name']]);
                }),
            Action::make('suspend')
                ->authorize('suspendCustomer')
                ->visible(fn (User $record): bool => $record->isActive())
                ->requiresConfirmation()
                ->action(function (User $record): void {
                    Gate::authorize('suspendCustomer', $record);
                    $record->forceFill(['status' => UserStatus::Suspended, 'suspended_at' => now()])->save();
                    activity('customer')->causedBy(auth()->user())->performedOn($record)->event('suspended')->log('Suspended buyer account');
                }),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListCustomers::route('/')];
    }
}

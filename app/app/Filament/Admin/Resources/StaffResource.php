<?php

namespace App\Filament\Admin\Resources;

use App\Auth\Roles;
use App\Enums\AccountType;
use App\Enums\UserStatus;
use App\Filament\Admin\Resources\StaffResource\Pages\ListStaff;
use App\Models\Role;
use App\Models\User;
use App\Support\Database\LockManager;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class StaffResource extends Resource
{
    protected static ?string $model = User::class;

    protected static ?string $modelLabel = 'staff account';

    protected static ?string $slug = 'staff';

    /** @return Builder<User> */
    public static function getEloquentQuery(): Builder
    {
        return User::query()->where('account_type', AccountType::Staff)->with('roles');
    }

    public static function getViewAnyAuthorizationResponse(): Response
    {
        return Gate::inspect('viewAnyStaff', User::class);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->searchable(),
            TextColumn::make('email')->searchable(),
            TextColumn::make('roles.name')->label('Role')->badge(),
            TextColumn::make('status')->badge(),
            TextColumn::make('last_login_at')->dateTime()->placeholder('No sign-in yet'),
        ])->recordActions([
            Action::make('manage')
                ->authorize('manageStaff')
                ->visible(fn (User $record): bool => $record->getKey() !== auth()->id())
                ->fillForm(fn (User $record): array => ['role' => $record->getRoleNames()->first(), 'status' => $record->status->value])
                ->schema([
                    Select::make('role')->options(fn () => Role::query()->where('guard_name', 'web')->orderBy('name')->pluck('name', 'name'))->required(),
                    Select::make('status')->options(UserStatus::class)->required(),
                ])
                ->action(function (User $record, array $data): void {
                    Gate::authorize('manageStaff', $record);
                    $staff = auth()->user();
                    abort_unless($staff instanceof User && $record->isNot($staff), 403);

                    DB::transaction(function () use ($staff, $record, $data): void {
                        app(LockManager::class)->acquire('staff-role-changes');
                        $staff = $staff->fresh();
                        abort_unless($staff instanceof User && $staff->isActive() && $staff->can('manageStaff', $record), 403);
                        $record = User::query()->whereKey($record->id)->lockForUpdate()->firstOrFail();
                        $role = Role::query()->where('guard_name', 'web')->where('name', $data['role'])->firstOrFail();
                        if (! $staff->isSuperAdmin()) {
                            $available = $staff->getAllPermissions()->pluck('name');
                            $required = $role->permissions()->pluck('name')->merge($record->getAllPermissions()->pluck('name'));
                            if ($record->hasRole(Roles::SUPER_ADMIN) || $role->name === Roles::SUPER_ADMIN || $required->diff($available)->isNotEmpty()) {
                                throw ValidationException::withMessages(['role' => 'You can only manage access within your own permissions.']);
                            }
                        }
                        $status = UserStatus::from($data['status']);
                        $record->syncRoles([$role]);
                        $record->forceFill([
                            'status' => $status,
                            'suspended_at' => $status === UserStatus::Suspended ? now() : null,
                        ])->save();
                        activity('staff')->causedBy($staff)->performedOn($record)->event('access_updated')->log('Changed staff role or status');
                    });
                }),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListStaff::route('/')];
    }
}

<?php

namespace App\Filament\Admin\Pages;

use App\Auth\Permissions;
use Filament\Pages\SettingsPage;
use Illuminate\Support\Facades\Gate;

abstract class MarketplaceSettingsPage extends SettingsPage
{
    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
        parent::mount();
    }

    public static function canAccess(): bool
    {
        return Gate::allows(Permissions::SETTINGS_MANAGE);
    }

    public function canEdit(): bool
    {
        return static::canAccess();
    }
}

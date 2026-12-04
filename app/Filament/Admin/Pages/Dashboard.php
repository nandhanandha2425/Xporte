<?php

namespace App\Filament\Admin\Pages;

use App\Auth\Permissions;
use App\Models\User;
use Filament\Pages\Dashboard as BaseDashboard;

/** The admin dashboard (Phase 2 adds the counts, funnel and attention lists). */
class Dashboard extends BaseDashboard
{
    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->isStaff() && $user->can(Permissions::DASHBOARD_VIEW);
    }
}

<?php

namespace App\Filament\Vendor\Pages;

use App\Models\User;
use Filament\Pages\Dashboard as BaseDashboard;

/** The vendor dashboard (Phase 3 adds the application status page and product summaries). */
class Dashboard extends BaseDashboard
{
    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->isVendor();
    }
}

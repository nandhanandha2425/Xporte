<?php

namespace App\Providers\Filament;

use App\Filament\Shared\Auth\AccountAppAuthentication;
use App\Filament\Shared\Auth\InitialsAvatarProvider;
use App\Filament\Shared\Pages\ResetPassword;
use App\Filament\Shared\PanelBranding;
use App\Filament\Vendor\Pages\Auth\Register;
use App\Filament\Vendor\Pages\Dashboard;
use App\Http\Middleware\RequireApprovedVendor;
use App\Http\Middleware\SetDatabaseContext;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Widgets\AccountWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/**
 * The vendor panel at /vendor (docs/plan.md §9.2). Vendor users only; suspended vendors are refused (AC-05).
 * Two-factor sign-in is optional for vendors. Registration arrives in Phase 3.
 */
class VendorPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        $panel = $panel
            ->id('vendor')
            ->path('vendor')
            ->brandName(config('app.name').' Supplier Centre');

        return PanelBranding::configure($panel)
            ->login()
            ->registration(Register::class)
            ->passwordReset(resetAction: ResetPassword::class)
            ->defaultAvatarProvider(InitialsAvatarProvider::class)
            ->profile(isSimple: false)
            ->multiFactorAuthentication([AccountAppAuthentication::make()->recoverable()->brandName((string) config('app.name'))])
            ->strictAuthorization()
            ->colors([
                'primary' => PanelBranding::primaryColor(),
                'gray' => Color::Zinc,
            ])
            ->discoverResources(in: app_path('Filament/Vendor/Resources'), for: 'App\Filament\Vendor\Resources')
            ->discoverPages(in: app_path('Filament/Vendor/Pages'), for: 'App\Filament\Vendor\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Vendor/Widgets'), for: 'App\Filament\Vendor\Widgets')
            ->widgets([
                AccountWidget::class,
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                SetDatabaseContext::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
                RequireApprovedVendor::class,
            ])
            ->persistentMiddleware([
                RequireApprovedVendor::class,
            ]);
    }
}

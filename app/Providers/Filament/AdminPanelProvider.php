<?php

namespace App\Providers\Filament;

use App\Filament\Admin\Pages\Dashboard;
use App\Filament\Shared\Pages\ResetPassword;
use App\Http\Controllers\Storefront\OfferController;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetDatabaseContext;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Auth\MultiFactor\Http\Middleware\EnsureMultiFactorAuthenticationIsEnabled;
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
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/**
 * The admin panel at /admin (docs/plan.md §9.1). Staff only; two-factor sign-in with an authenticator app is
 * required, with recovery codes. Every resource must have a policy (strict authorization, AC-02).
 */
class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->brandName(config('app.name').' Admin')
            ->login()
            ->passwordReset(resetAction: ResetPassword::class)
            ->profile(isSimple: false)
            ->multiFactorAuthentication(
                [AppAuthentication::make()->recoverable()->brandName((string) config('app.name'))],
                isRequired: true,
            )
            ->persistentMiddleware([EnsureMultiFactorAuthenticationIsEnabled::class])
            ->authenticatedRoutes(function (): void {
                Route::middleware([EnsureMultiFactorAuthenticationIsEnabled::class, 'private:no-referrer'])->group(function (): void {
                    Route::get('/offers/{number}/preview', [OfferController::class, 'preview'])->name('offers.preview');
                    Route::get('/offers/{number}/pdf', [OfferController::class, 'download'])->name('offers.pdf');
                });
            })
            ->strictAuthorization()
            ->colors([
                'primary' => Color::Red,
                'gray' => Color::Slate,
            ])
            ->discoverResources(in: app_path('Filament/Admin/Resources'), for: 'App\Filament\Admin\Resources')
            ->discoverPages(in: app_path('Filament/Admin/Pages'), for: 'App\Filament\Admin\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Admin/Widgets'), for: 'App\Filament\Admin\Widgets')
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
                SecurityHeaders::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}

<?php

namespace App\Filament\Shared;

use Filament\Panel;

/** Shared logo, favicon, and logo-orange primary color palette for Filament admin and vendor panels. */
final class PanelBranding
{
    public static function configure(Panel $panel): Panel
    {
        return $panel
            ->brandLogo(fn (): string => asset('images/brand/xporte-logo.png'))
            ->darkModeBrandLogo(fn (): string => asset('images/brand/xporte-logo-dark.png'))
            ->brandLogoHeight('2.5rem')
            ->favicon(fn (): string => asset('images/brand/xporte-icon.png'));
    }

    /** @return array<int, string> */
    public static function primaryColor(): array
    {
        return [
            50 => '#fff7ed',
            100 => '#ffedd5',
            200 => '#fed7aa',
            300 => '#fdba74',
            400 => '#fb923c',
            500 => '#fe5802',
            600 => '#cf4300',
            700 => '#b53a00',
            800 => '#9a3412',
            900 => '#7c2d12',
            950 => '#431407',
        ];
    }
}

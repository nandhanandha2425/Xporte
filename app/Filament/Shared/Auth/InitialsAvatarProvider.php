<?php

namespace App\Filament\Shared\Auth;

use Filament\AvatarProviders\Contracts\AvatarProvider;
use Filament\Facades\Filament;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;

/** Serves offline initials avatars as SVG data URIs so panels never call ui-avatars.com under CSP. */
final class InitialsAvatarProvider implements AvatarProvider
{
    public function get(Model|Authenticatable $record): string
    {
        $initials = str(Filament::getNameForDefaultAvatar($record))
            ->trim()
            ->explode(' ')
            ->map(function (string $segment): string {
                $letters = preg_replace('/^[^\p{L}\p{N}]+/u', '', $segment) ?? '';

                return $letters !== '' ? mb_strtoupper(mb_substr($letters, 0, 1)) : '';
            })
            ->filter()
            ->take(2)
            ->implode('');

        $label = htmlspecialchars($initials !== '' ? $initials : 'U', ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64">'
            .'<circle cx="32" cy="32" r="32" fill="#041a39"/>'
            .'<text x="50%" y="50%" dominant-baseline="central" text-anchor="middle" fill="#ffffff" '
            .'font-family="Inter,ui-sans-serif,system-ui,sans-serif" font-size="24" font-weight="600">'.$label.'</text>'
            .'</svg>';

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }
}

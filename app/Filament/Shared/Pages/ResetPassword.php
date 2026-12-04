<?php

namespace App\Filament\Shared\Pages;

use App\Support\Database\DatabaseContext;
use Filament\Auth\Http\Responses\Contracts\PasswordResetResponse;
use Filament\Auth\Pages\PasswordReset\ResetPassword as BaseResetPassword;

/**
 * Filament's reset page, run in the system database context: the user is not signed in while choosing a new password,
 * and row-level security would otherwise hide their row, so the new password would silently not be saved. The
 * signed link, reset token, rate limits and panel access check are all still enforced by Filament.
 */
class ResetPassword extends BaseResetPassword
{
    public function resetPassword(): ?PasswordResetResponse
    {
        return app(DatabaseContext::class)->asSystem(fn () => parent::resetPassword());
    }
}

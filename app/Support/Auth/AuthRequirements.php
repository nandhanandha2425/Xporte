<?php

namespace App\Support\Auth;

/**
 * Resolves whether admin MFA and email OTP verification are enforced.
 *
 * Switches in config/marketplace.php may only relax these checks when running in the `local` environment;
 * testing and production always enforce both controls.
 */
final class AuthRequirements
{
    public static function requireAdminMfa(): bool
    {
        return ! app()->isLocal() || (bool) config('marketplace.auth.require_admin_mfa', true);
    }

    public static function requireEmailVerification(): bool
    {
        return ! app()->isLocal() || (bool) config('marketplace.auth.require_email_verification', true);
    }
}

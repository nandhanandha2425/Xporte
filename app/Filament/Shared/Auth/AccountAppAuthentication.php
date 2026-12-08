<?php

namespace App\Filament\Shared\Auth;

use App\Support\Database\DatabaseContext;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthentication;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthenticationRecovery;
use Filament\Forms\Components\OneTimeCodeInput;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Contracts\Auth\Authenticatable;
use SensitiveParameter;

final class AccountAppAuthentication extends AppAuthentication
{
    /**
     * @param  Authenticatable&HasAppAuthentication&HasAppAuthenticationRecovery  $user
     * @return array<Component|Action|ActionGroup>
     */
    public function getChallengeFormComponents(Authenticatable $user): array
    {
        $components = parent::getChallengeFormComponents($user);

        if ($this->isRecoverable() && ($components[0] ?? null) instanceof OneTimeCodeInput) {
            // Validate missing OTP codes on the server instead of blocking submit with a stale
            // HTML5 `required` attribute before deferred `recoveryCode` input syncs.
            $components[0]
                ->required(false)
                ->markAsRequired(fn (Get $get): bool => (! $get('useRecoveryCode')) || blank($get('recoveryCode')))
                ->rule('required', fn (Get $get): bool => (! $get('useRecoveryCode')) || blank($get('recoveryCode')));
        }

        return $components;
    }

    public function verifyRecoveryCode(#[SensitiveParameter] string $recoveryCode, ?HasAppAuthenticationRecovery $user = null): bool
    {
        // Filament has checked the password, but the challenge still runs before the session is authenticated.
        // Permit its locked account lookup and atomic recovery-code consumption under row-level security.
        return app(DatabaseContext::class)->asSystem(fn (): bool => parent::verifyRecoveryCode($recoveryCode, $user));
    }
}

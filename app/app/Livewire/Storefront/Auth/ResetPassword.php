<?php

namespace App\Livewire\Storefront\Auth;

use App\Domain\Quotations\GuestTracking;
use App\Models\User;
use App\Support\Database\DatabaseContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use SensitiveParameter;

/**
 * Chooses a new password from an emailed link. Buyer accounts only; setting a password also turns a guest account
 * into a full account. Runs in the system context because the user is not signed in.
 */
#[Title('Choose a new password')]
class ResetPassword extends Component
{
    #[Locked]
    public string $token = '';

    public string $email = '';

    public string $password = '';

    public string $password_confirmation = '';

    public function mount(#[SensitiveParameter] string $token): void
    {
        $this->token = $token;
        $this->email = (string) request()->query('email', '');
    }

    public function resetPassword(DatabaseContext $context, GuestTracking $tracking): void
    {
        try {
            $data = $this->validate([
                'email' => ['required', 'string', 'email', 'max:255'],
                'password' => ['required', 'string', 'confirmed', PasswordRule::defaults()],
                'password_confirmation' => ['required', 'string'],
            ]);
        } finally {
            $this->reset('password', 'password_confirmation');
        }

        $key = 'storefront-password-reset:'.request()->ip();
        if (RateLimiter::tooManyAttempts($key, 10)) {
            throw ValidationException::withMessages(['email' => __('auth.throttle', ['seconds' => RateLimiter::availableIn($key)])]);
        }
        RateLimiter::hit($key, 900);

        // Supplier and staff accounts reset their password in their own panel. The refusal is thrown inside the
        // broker's timebox, and every failure shows the same message, so this form does not reveal which email
        // addresses have accounts.
        try {
            $status = $context->asSystem(fn () => Password::broker()->reset(
                [
                    'email' => Str::lower(trim($data['email'])),
                    'password' => $data['password'],
                    'password_confirmation' => $data['password_confirmation'],
                    'token' => $this->token,
                ],
                function (User $user, #[SensitiveParameter] string $password) use ($tracking): void {
                    if (! $user->isCustomer() || ! $user->isActive()) {
                        throw new AuthorizationException;
                    }

                    DB::transaction(function () use ($user, $password, $tracking): void {
                        $wasGuest = $user->is_guest;
                        $user->forceFill([
                            'password' => $password,
                            'is_guest' => false,
                            'remember_token' => Str::random(60),
                        ])->save();

                        if ($wasGuest) {
                            $tracking->revokeForCustomer($user, 'password_set');
                        }
                    });

                    event(new PasswordReset($user));
                },
            ));
        } catch (AuthorizationException) {
            $status = Password::INVALID_USER;
        }

        if ($status !== Password::PASSWORD_RESET) {
            $this->addError('email', 'This reset link is invalid or has expired. Please request a new one.');

            return;
        }

        session()->flash('status', __($status));
        $this->redirectRoute('login');
    }

    public function render(): View
    {
        return view('livewire.storefront.auth.reset-password');
    }
}

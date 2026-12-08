<?php

namespace App\Livewire\Storefront\Auth;

use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Buyer sign-in. Supplier and staff accounts are pointed to their own sign-in pages (AC-06). */
#[Title('Sign in')]
class Login extends Component
{
    public string $email = '';

    public string $password = '';

    public bool $remember = false;

    public function authenticate(): void
    {
        $this->email = Str::lower(trim($this->email));
        try {
            $credentials = $this->validate([
                'email' => ['required', 'string', 'email', 'max:255'],
                'password' => ['required', 'string', 'max:255'],
            ]);
        } finally {
            $this->reset('password');
        }

        $ip = (string) request()->ip();
        $secret = (string) config('app.key');
        $key = 'storefront-login:'.hash_hmac('sha256', $this->email.'|'.$ip, $secret);
        $networkKey = 'storefront-login-ip:'.hash_hmac('sha256', $ip, $secret);
        foreach ([$key => 5, $networkKey => 30] as $limitKey => $limit) {
            if (RateLimiter::tooManyAttempts($limitKey, $limit)) {
                throw ValidationException::withMessages([
                    'email' => __('auth.throttle', ['seconds' => RateLimiter::availableIn($limitKey)]),
                ]);
            }
        }

        $refusal = null;
        $signedIn = Auth::attemptWhen(
            $credentials,
            function (User $user) use (&$refusal): bool {
                $refusal = match (true) {
                    $user->isVendor() => 'This is a supplier account. Please sign in at the Supplier Centre.',
                    $user->isStaff() => 'Staff accounts sign in to the admin panel.',
                    ! $user->isActive() => 'This account is suspended. Please contact us for help.',
                    default => null,
                };

                return $refusal === null;
            },
            $this->remember,
        );

        if (! $signedIn) {
            RateLimiter::hit($key, 60);
            RateLimiter::hit($networkKey, 60);
            throw ValidationException::withMessages(['email' => $refusal ?? __('auth.failed')]);
        }

        RateLimiter::clear($key);
        session()->regenerate();

        $this->redirectIntended(route('account'));
    }

    public function render(): View
    {
        return view('livewire.storefront.auth.login');
    }
}

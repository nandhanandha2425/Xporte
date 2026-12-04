<?php

namespace App\Livewire\Storefront\Auth;

use App\Support\Database\DatabaseContext;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Requests a password reset link. The reply is the same whether or not the address has an account. Supplier and staff
 * accounts receive a link to their own panel (User::sendPasswordResetNotification).
 */
#[Title('Reset your password')]
class ForgotPassword extends Component
{
    public string $email = '';

    public ?string $status = null;

    public function sendLink(DatabaseContext $context): void
    {
        $this->validate(['email' => ['required', 'string', 'email', 'max:255']]);

        $key = 'storefront-password-link:'.request()->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['email' => __('auth.throttle', ['seconds' => RateLimiter::availableIn($key)])]);
        }
        RateLimiter::hit($key, 900);

        $context->asSystem(fn () => Password::broker()->sendResetLink(['email' => strtolower(trim($this->email))]));

        $this->reset('email');
        $this->status = 'If an account exists for that email, we have sent a link to reset the password. The link works for 60 minutes.';
    }

    public function render(): View
    {
        return view('livewire.storefront.auth.forgot-password');
    }
}

<?php

namespace App\Livewire\Storefront\Auth;

use App\Domain\Accounts\CustomerAccounts;
use App\Domain\Security\EmailOtp;
use App\Enums\OtpPurpose;
use App\Support\Auth\AuthRequirements;
use Illuminate\Contracts\View\View;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Buyer registration. The email address is confirmed with a 6-digit code before the account area opens. */
#[Title('Create a buyer account')]
class Register extends Component
{
    public string $name = '';

    public string $email = '';

    public string $phone = '';

    public string $company_name = '';

    public string $password = '';

    public string $password_confirmation = '';

    public bool $terms = false;

    public function register(CustomerAccounts $accounts, EmailOtp $otp): void
    {
        try {
            $data = $this->validate([
                'name' => ['required', 'string', 'max:120'],
                'email' => ['required', 'string', 'email:rfc,strict', 'max:255'],
                'phone' => ['nullable', 'string', 'regex:/^\+?[0-9][0-9 ]{8,16}$/'],
                'company_name' => ['nullable', 'string', 'max:160'],
                'password' => ['required', 'string', 'confirmed', Password::defaults()],
                'terms' => ['accepted'],
            ], ['phone.regex' => 'Enter a phone number with 10 to 15 digits.']);
        } finally {
            $this->reset('password', 'password_confirmation');
        }

        $key = 'storefront-register:'.request()->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['email' => 'Too many accounts created from this network. Please try again later.']);
        }

        $taken = ValidationException::withMessages(['email' => 'An account with this email already exists. Sign in, or reset your password.']);
        if ($accounts->emailIsTaken($data['email'])) {
            throw $taken;
        }

        try {
            $user = $accounts->register([
                'name' => $data['name'],
                'email' => $data['email'],
                'phone' => $data['phone'] ?: null,
                'company_name' => $data['company_name'] ?: null,
            ], $data['password']);
        } catch (UniqueConstraintViolationException) {
            throw $taken;
        }

        RateLimiter::hit($key, 3600);
        Auth::login($user);
        session()->regenerate();

        if (! AuthRequirements::requireEmailVerification()) {
            $accounts->markEmailVerified($user);
            $this->redirectRoute('account');

            return;
        }

        $otp->send($user->email, OtpPurpose::EmailVerification, $user, request()->ip());

        $this->redirectRoute('verification.notice');
    }

    public function render(): View
    {
        return view('livewire.storefront.auth.register');
    }
}

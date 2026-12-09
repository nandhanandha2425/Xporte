<?php

namespace App\Livewire\Storefront\Auth;

use App\Domain\Accounts\CustomerAccounts;
use App\Domain\Security\EmailOtp;
use App\Domain\Security\OtpResult;
use App\Enums\OtpPurpose;
use App\Models\User;
use App\Settings\SecuritySettings;
use App\Support\Auth\AuthRequirements;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Confirms a buyer's email with the 6-digit code using the configured security limits. */
#[Title('Confirm your email')]
class VerifyEmail extends Component
{
    public string $code = '';

    public int $resendIn = 0;

    public ?string $notice = null;

    public function mount(EmailOtp $otp, CustomerAccounts $accounts): void
    {
        if (! AuthRequirements::requireEmailVerification()) {
            $accounts->markEmailVerified($this->user());
            $this->redirectRoute('account');

            return;
        }

        if ($this->user()->email_verified_at !== null) {
            $this->redirectRoute('account');

            return;
        }

        $this->resendIn = $otp->secondsUntilResend($this->user()->email, OtpPurpose::EmailVerification);
    }

    public function verify(EmailOtp $otp, CustomerAccounts $accounts): void
    {
        try {
            $data = $this->validate(['code' => ['required', 'string', 'regex:/^\s*\d{3}\s?\d{3}\s*$/']], [
                'code.regex' => 'Enter the 6-digit code from the email.',
            ]);
        } finally {
            $this->reset('code');
        }

        $user = $this->user();
        $result = $otp->verify($user->email, OtpPurpose::EmailVerification, $data['code'], $user, request()->ip());

        if ($result !== OtpResult::Verified) {
            $this->addError('code', $result->message());

            return;
        }

        $accounts->markEmailVerified($user);
        session()->flash('status', $result->message());
        $this->redirectRoute('account');
    }

    public function resend(EmailOtp $otp): void
    {
        $user = $this->user();
        $result = $otp->send($user->email, OtpPurpose::EmailVerification, $user, request()->ip());

        $this->notice = $result->message();
        $this->resendIn = $otp->secondsUntilResend($user->email, OtpPurpose::EmailVerification);
    }

    private function user(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User && $user->isCustomer() && $user->isActive(), 403);

        return $user;
    }

    public function render(SecuritySettings $security): View
    {
        $ttlMinutes = $security->otp_ttl_minutes;

        return view('livewire.storefront.auth.verify-email', [
            'email' => $this->user()->email,
            'expiryWindow' => $ttlMinutes.' '.Str::plural('minute', $ttlMinutes),
        ]);
    }
}

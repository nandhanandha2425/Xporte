<?php

namespace App\Notifications;

use App\Enums\OtpPurpose;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use SensitiveParameter;

/** Emails a one-time code. Sent from the marketplace only; contains no other party's details (PV-07). */
class EmailCode extends Notification
{
    use Queueable;

    public function __construct(
        #[SensitiveParameter] private readonly string $code,
        private readonly OtpPurpose $purpose,
        private readonly int $minutes,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $action = match ($this->purpose) {
            OtpPurpose::EmailVerification => 'confirm your email address',
            OtpPurpose::QuotationVerification => 'confirm your quotation request',
            OtpPurpose::TrackingRenewal => 'renew your quotation tracking link',
            OtpPurpose::OfferDecision => 'confirm your decision on the offer',
        };

        return (new MailMessage)
            ->subject(config('app.name').': your verification code')
            ->greeting('Your verification code')
            ->line("Use this code to {$action}:")
            ->line("**{$this->code}**")
            ->line("It expires in {$this->minutes} minutes. If you did not ask for it, you can ignore this email.");
    }
}

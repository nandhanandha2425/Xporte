<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use SensitiveParameter;

final class QuotationReceived extends Notification
{
    public function __construct(
        private readonly string $code,
        #[SensitiveParameter] private readonly ?string $trackingLink,
        #[SensitiveParameter] private readonly ?string $passwordLink,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage)
            ->subject('Quotation request '.$this->code.' received')
            ->line('We received quotation request '.$this->code.'. Our team will review your requirements.')
            ->action('Track your request', $this->trackingLink ?? route('storefront.quotations.index'));

        if ($this->passwordLink !== null) {
            $message->line('To see your requests in an account, [set a password]('.$this->passwordLink.').');
        }

        return $message;
    }
}

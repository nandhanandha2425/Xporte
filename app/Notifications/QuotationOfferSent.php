<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class QuotationOfferSent extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        private readonly string $number,
        private readonly string $code,
        private readonly bool $guest,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage)
            ->subject('Quotation '.$this->number.' is ready')
            ->line('Your marketplace offer is ready to review.');

        return $this->guest
            ? $message->line('Open your original tracking link or request a new one for '.$this->code.'.')->action('Track your quotation', route('storefront.quote.track'))
            : $message->action('Review your quotation', route('storefront.quotations.show', ['code' => $this->code]));
    }
}

<?php

namespace App\Notifications;

use Filament\Notifications\Notification as PanelNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class QuotationReminder extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $subject,
        private readonly string $message,
        private readonly ?string $url = null,
    ) {
        // The approved database queue inserts this notification in the same transaction as its reminder marker.
        $this->onConnection('database');
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)->subject($this->subject)->line($this->message);

        return $this->url === null ? $mail : $mail->action('Open quotation', $this->url);
    }

    /** @return array<string, mixed> */
    public function toDatabase(object $notifiable): array
    {
        return PanelNotification::make()->title($this->subject)->body($this->message)->getDatabaseMessage();
    }
}

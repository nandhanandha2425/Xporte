<?php

namespace App\Notifications;

use App\Enums\InventoryKind;
use App\Filament\Vendor\Resources\InventoryResource;
use Filament\Notifications\Notification as PanelNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class LowInventory extends Notification implements ShouldQueue
{
    public function __construct(
        private readonly string $productName,
        private readonly InventoryKind $kind,
        private readonly int $quantity,
    ) {
        $this->onConnection('database');
    }

    use Queueable;

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject('Inventory needs attention')->line($this->message())
            ->action('Manage inventory', InventoryResource::getUrl(panel: 'vendor'));
    }

    /** @return array<string, mixed> */
    public function toDatabase(object $notifiable): array
    {
        return PanelNotification::make()->warning()->title('Inventory needs attention')->body($this->message())->getDatabaseMessage();
    }

    private function message(): string
    {
        return $this->kind->getLabel().' for '.$this->productName.' is down to '.$this->quantity.'.';
    }
}

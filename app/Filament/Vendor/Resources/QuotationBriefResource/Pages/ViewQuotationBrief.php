<?php

namespace App\Filament\Vendor\Resources\QuotationBriefResource\Pages;

use App\Domain\Quotations\QuotationAssignments;
use App\Domain\Quotations\WorkspaceOperations;
use App\Enums\MessageChannel;
use App\Enums\ModerationStatus;
use App\Enums\VendorRequestStatus;
use App\Filament\Shared\Forms\SupplierResponseFields;
use App\Filament\Vendor\Resources\QuotationBriefResource;
use App\Models\QuotationMessage;
use App\Models\QuotationResponse;
use App\Models\QuotationVendorRequestItem;
use App\Models\User;
use App\Models\VendorQuotationBrief;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;

class ViewQuotationBrief extends ViewRecord
{
    protected static string $resource = QuotationBriefResource::class;

    protected function hasInfolist(): bool
    {
        return true;
    }

    public function content(Schema $schema): Schema
    {
        $brief = $this->brief();
        $response = QuotationResponse::query()->where('request_id', $brief->id)->where('vendor_id', $brief->vendor_id)
            ->where('is_current', true)->with('lines.requestItem')->first();

        $messages = QuotationMessage::query()->where('channel', MessageChannel::Vendor)->where('vendor_request_id', $brief->id)
            ->where('vendor_id', $brief->vendor_id)->latest('id')->limit(50)
            ->get(['id', 'sender_role', 'body', 'sent_at', 'created_at']);

        return $schema->components([
            View::make('filament.quotations.brief')->viewData([
                'brief' => $brief,
                'items' => $brief->items()->orderBy('sort_order')->get(),
                'response' => $response,
            ]),
            Section::make('Messages with the marketplace team')->schema([
                View::make('filament.quotations.vendor-messages')->viewData(['messages' => $messages]),
            ]),
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('sendMessage')->label('Write message')
                ->authorize(fn (): bool => QuotationBriefResource::canView($this->brief()))
                ->schema([Textarea::make('body')->label('Message')->required()->maxLength(6000)
                    ->helperText('Keep contact and payment details out of your message.')])
                ->action(function (array $data, WorkspaceOperations $workspace): void {
                    $message = $workspace->receiveFromVendor($this->actor(), $this->brief()->id, $data['body']);
                    $this->saved($message->moderation_status === ModerationStatus::Flagged ? 'Message under review' : 'Message sent');
                }),
            Action::make('submitResponse')->label('Submit response')
                ->authorize(fn (): bool => QuotationBriefResource::canView($this->brief()))
                ->visible(fn (): bool => $this->isOpen())
                ->schema(fn (): array => SupplierResponseFields::forItems($this->brief()->items()->orderBy('sort_order')->get()->mapWithKeys(
                    fn (QuotationVendorRequestItem $item): array => [$item->id => $item->product_name.' · '.$item->quantity.' '.$item->unit],
                )->all()))
                ->action(function (array $data, QuotationAssignments $assignments): void {
                    $assignments->respond($this->actor(), $this->brief()->id, $data, $data['request_key']);
                    $this->saved('Response sent');
                }),
            Action::make('decline')->label('Decline')->color('gray')
                ->authorize(fn (): bool => QuotationBriefResource::canView($this->brief()))
                ->visible(fn (): bool => $this->isOpen())
                ->schema([Textarea::make('reason')->maxLength(500)])
                ->action(function (array $data, QuotationAssignments $assignments): void {
                    $assignments->decline($this->actor(), $this->brief()->id, $data['reason'] ?? null);
                    $this->saved('Brief declined');
                }),
        ];
    }

    private function isOpen(): bool
    {
        return in_array($this->brief()->status, [VendorRequestStatus::Pending, VendorRequestStatus::Overdue], true);
    }

    private function brief(): VendorQuotationBrief
    {
        $record = $this->getRecord();
        abort_unless($record instanceof VendorQuotationBrief, 404);

        return $record;
    }

    private function actor(): User
    {
        $actor = auth()->user();
        abort_unless($actor instanceof User, 403);

        return $actor;
    }

    private function saved(string $title): void
    {
        $this->brief()->refresh();
        Notification::make()->success()->title($title)->send();
    }
}

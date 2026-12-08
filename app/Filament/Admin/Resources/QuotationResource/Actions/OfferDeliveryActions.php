<?php

namespace App\Filament\Admin\Resources\QuotationResource\Actions;

use App\Domain\Quotations\OfferDecisions;
use App\Domain\Quotations\OfferDelivery;
use App\Domain\Quotations\QuotationWorkflow;
use App\Enums\OfferStatus;
use App\Enums\QuotationStatus;
use App\Models\Quotation;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class OfferDeliveryActions
{
    /** @return list<Action> */
    public static function forQuotation(Quotation $quotation): array
    {
        $offer = $quotation->offers()->latest('revision')->first();
        $sent = $quotation->offers()->where('status', OfferStatus::Sent)->first();
        $actions = [];

        if ($offer?->status === OfferStatus::Draft) {
            $actions[] = Action::make('previewOffer')->label('Preview draft PDF')
                ->authorize(fn (): bool => Gate::allows('buildOffer', $quotation))
                ->visible(fn (): bool => Gate::allows('buildOffer', $quotation))
                ->url(route('filament.admin.offers.preview', ['number' => $offer->number]), shouldOpenInNewTab: true);
            $actions[] = Action::make('sendOffer')->label('Send offer')
                ->authorize(fn (): bool => Gate::allows('sendOffer', $quotation))
                ->requiresConfirmation()
                ->modalDescription('This creates the final PDF and shares the offer with the buyer.')
                ->schema([
                    Hidden::make('key')->default(fn (): string => (string) Str::uuid())->required()->uuid(),
                    Hidden::make('version')->default($offer->lock_version)->required()->rule('integer'),
                ])
                ->action(function (array $data, OfferDelivery $delivery) use ($quotation, $offer): void {
                    if ((int) $data['version'] !== $offer->lock_version) {
                        throw new ConflictHttpException('The offer changed. Refresh before sending.');
                    }
                    $delivery->send(self::actor(), $quotation, $offer, $data['key']);
                    $quotation->refresh();
                    Notification::make()->success()->title('Quotation offer sent')->send();
                });
        }

        if ($sent !== null && $quotation->status === QuotationStatus::QuoteSent) {
            $actions[] = Action::make('recordOfferDecision')->label('Record buyer decision')
                ->authorize(fn (): bool => Gate::allows('recordDecision', $quotation))
                ->schema([
                    Hidden::make('key')->default(fn (): string => (string) Str::uuid())->required()->uuid(),
                    Select::make('decision')->options([
                        QuotationStatus::Accepted->value => 'Accepted',
                        QuotationStatus::Rejected->value => 'Rejected',
                        QuotationStatus::Negotiation->value => 'Requested changes',
                    ])->required(),
                    Textarea::make('reason')->required()->maxLength(500),
                ])
                ->action(function (array $data, OfferDecisions $decisions) use ($quotation, $sent): void {
                    $decisions->record(self::actor(), $quotation, $sent, QuotationStatus::from($data['decision']), $data['key'], $data['reason']);
                    Notification::make()->success()->title('Buyer decision recorded')->send();
                });
        }

        foreach ([QuotationStatus::Cancelled, QuotationStatus::Completed] as $status) {
            if (! app(QuotationWorkflow::class)->allows($quotation->status, $status)) {
                continue;
            }
            $actions[] = Action::make($status->value.'Quotation')
                ->label($status === QuotationStatus::Cancelled ? 'Cancel quotation' : 'Complete quotation')
                ->color($status === QuotationStatus::Cancelled ? 'danger' : 'gray')
                ->authorize(fn (): bool => Gate::allows('close', $quotation))
                ->schema([Textarea::make('reason')->required()->maxLength(500)])
                ->action(function (array $data, QuotationWorkflow $workflow) use ($quotation, $status): void {
                    $workflow->transition($quotation, $status, self::actor(), $data['reason']);
                    $quotation->refresh();
                    Notification::make()->success()->title($status->getLabel())->send();
                });
        }

        return $actions;
    }

    private static function actor(): User
    {
        $actor = auth()->user();
        abort_unless($actor instanceof User, 403);

        return $actor;
    }
}

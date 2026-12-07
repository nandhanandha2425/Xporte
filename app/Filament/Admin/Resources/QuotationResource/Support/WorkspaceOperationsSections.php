<?php

namespace App\Filament\Admin\Resources\QuotationResource\Support;

use App\Domain\Quotations\WorkspaceOperations;
use App\Enums\AccountType;
use App\Enums\FollowUpChannel;
use App\Enums\MessageChannel;
use App\Enums\ModerationStatus;
use App\Enums\UserStatus;
use App\Models\InternalNote;
use App\Models\Quotation;
use App\Models\QuotationFollowUp;
use App\Models\QuotationMessage;
use App\Models\QuotationVendorRequest;
use App\Models\User;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

final class WorkspaceOperationsSections
{
    /** @return list<Section> */
    public function forQuotation(Quotation $quotation): array
    {
        $sections = [];
        if (Gate::allows('relayMessages', $quotation)) {
            $sections[] = $this->messages($quotation);
        }
        if (Gate::allows('viewAny', QuotationFollowUp::class)) {
            $sections[] = $this->followUps($quotation);
        }
        if (Gate::allows('viewAny', InternalNote::class)) {
            $sections[] = $this->notes($quotation);
        }

        return $sections;
    }

    private function messages(Quotation $quotation): Section
    {
        $messages = $quotation->messages()->latest('id')->limit(100)->get();
        $suppliers = $quotation->vendorRequests()->with('vendor:id,company_name')->get()->keyBy('id');

        return Section::make('Messages')->schema([
            Actions::make([
                Action::make('sendMessage')->label('Write message')
                    ->authorize(fn (): bool => Gate::allows('relayMessages', $quotation))
                    ->schema([
                        Select::make('channel')->label('Recipient channel')->options(MessageChannel::class)->live()->required(),
                        Select::make('vendor_request_id')->label('Supplier')
                            ->options($suppliers->map(fn (QuotationVendorRequest $request): string => $request->vendor->company_name ?? 'Supplier')->all())
                            ->visible(fn (Get $get): bool => $get('channel') === MessageChannel::Vendor->value)
                            ->required(fn (Get $get): bool => $get('channel') === MessageChannel::Vendor->value),
                        Select::make('relay_from_id')->label('Copy a reviewed message (optional)')
                            ->options(fn (Get $get): array => $this->relayOptions($messages, $get('channel')))
                            ->searchable()->live()
                            ->afterStateUpdated(function (Set $set, Get $get, mixed $state) use ($messages): void {
                                if (isset($this->relayOptions($messages, $get('channel'))[(int) $state])) {
                                    $set('body', $messages->firstWhere('id', (int) $state)?->body);
                                }
                            }),
                        Textarea::make('body')->label('Message')->required()->maxLength(6000)
                            ->helperText('Review the final message before sending. Detected contact details are removed.'),
                    ])
                    ->action(function (array $data, WorkspaceOperations $workspace) use ($quotation): void {
                        $workspace->send(
                            $this->actor(),
                            $quotation,
                            MessageChannel::from($data['channel']),
                            $data['body'],
                            isset($data['vendor_request_id']) ? (int) $data['vendor_request_id'] : null,
                            isset($data['relay_from_id']) ? (int) $data['relay_from_id'] : null,
                        );
                        $this->saved('Message sent');
                    }),
            ]),
            View::make('filament.quotations.messages')->viewData(['messages' => $messages, 'suppliers' => $suppliers]),
        ])->collapsed();
    }

    /** @param Collection<int, QuotationMessage> $messages
     * @return array<int, string>
     */
    private function relayOptions(Collection $messages, ?string $channel): array
    {
        if ($channel === null) {
            return [];
        }

        return $messages->filter(fn (QuotationMessage $message): bool => $message->channel->value !== $channel
            && $message->sent_at !== null
            && in_array($message->moderation_status, [ModerationStatus::Clean, ModerationStatus::Cleared], true))
            ->mapWithKeys(fn (QuotationMessage $message): array => [
                $message->id => $message->channel->getLabel().' · '.$message->sent_at?->toDayDateTimeString().' · #'.$message->id,
            ])->all();
    }

    private function followUps(Quotation $quotation): Section
    {
        $followUps = $quotation->followUps()->with('owner:id,name')->orderByRaw('completed_at is not null')->orderBy('due_at')->get();
        $staff = User::query()->where('account_type', AccountType::Staff)->where('status', UserStatus::Active)->orderBy('name')->get();
        $eligible = $staff->filter(fn (User $user): bool => Gate::forUser($user)->allows('viewAny', QuotationFollowUp::class));

        return Section::make('Follow-ups')->schema([
            Actions::make([
                Action::make('scheduleFollowUp')->label('Schedule follow-up')
                    ->authorize(fn (): bool => Gate::allows('create', QuotationFollowUp::class))
                    ->visible($quotation->closed_at === null)
                    ->schema([
                        Select::make('owner_id')->label('Assignee')->options($eligible->pluck('name', 'id')->all())
                            ->default($quotation->owner_id ?? auth()->id())->searchable()->required(),
                        DateTimePicker::make('due_at')->label('Due at')->minDate(now())->seconds(false)->required(),
                        Select::make('channel')->options(FollowUpChannel::class)->default(FollowUpChannel::Call->value)->required(),
                        Textarea::make('note')->maxLength(3000),
                    ])
                    ->action(function (array $data, WorkspaceOperations $workspace) use ($quotation): void {
                        $workspace->schedule(
                            $this->actor(),
                            $quotation,
                            (int) $data['owner_id'],
                            CarbonImmutable::parse($data['due_at']),
                            FollowUpChannel::from($data['channel']),
                            $data['note'] ?? null,
                        );
                        $this->saved('Follow-up scheduled');
                    }),
                Action::make('completeFollowUp')->label('Record outcome')
                    ->authorize(fn (): bool => Gate::allows('viewAny', QuotationFollowUp::class))
                    ->visible($followUps->contains(fn (QuotationFollowUp $followUp): bool => $followUp->completed_at === null))
                    ->schema([
                        Select::make('follow_up_id')->label('Follow-up')
                            ->options($followUps->whereNull('completed_at')->mapWithKeys(fn (QuotationFollowUp $followUp): array => [
                                $followUp->id => $followUp->channel->getLabel().' · '.$followUp->due_at->toDayDateTimeString().' · '.($followUp->owner->name ?? 'Unassigned'),
                            ])->all())->searchable()->required(),
                        Textarea::make('outcome')->maxLength(3000)->required(),
                    ])
                    ->action(function (array $data, WorkspaceOperations $workspace) use ($quotation): void {
                        $workspace->complete($this->actor(), $quotation, (int) $data['follow_up_id'], $data['outcome']);
                        $this->saved('Follow-up completed');
                    }),
            ]),
            View::make('filament.quotations.follow-ups')->viewData(['followUps' => $followUps]),
        ])->collapsed();
    }

    private function notes(Quotation $quotation): Section
    {
        $notes = InternalNote::query()->whereMorphedTo('notable', $quotation)->with('author:id,name')
            ->orderByDesc('is_pinned')->latest('id')->limit(100)->get();

        return Section::make('Internal notes')->schema([
            Actions::make([
                Action::make('addNote')->label('Add note')
                    ->authorize(fn (): bool => Gate::allows('create', InternalNote::class))
                    ->schema([
                        Textarea::make('body')->label('Note')->required()->maxLength(6000),
                        Toggle::make('is_pinned')->label('Pin note'),
                    ])
                    ->action(function (array $data, WorkspaceOperations $workspace) use ($quotation): void {
                        $workspace->addNote($this->actor(), $quotation, $data['body'], (bool) ($data['is_pinned'] ?? false));
                        $this->saved('Note added');
                    }),
            ]),
            View::make('filament.quotations.notes')->viewData(['notes' => $notes]),
        ])->collapsed();
    }

    private function actor(): User
    {
        $actor = auth()->user();
        abort_unless($actor instanceof User, 403);

        return $actor;
    }

    private function saved(string $title): void
    {
        Notification::make()->success()->title($title)->send();
    }
}

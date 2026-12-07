<?php

namespace App\Domain\Quotations;

use App\Domain\Moderation\ContactInfoDetector;
use App\Enums\AccountType;
use App\Enums\FollowUpChannel;
use App\Enums\MessageChannel;
use App\Enums\ModerationStatus;
use App\Enums\QuotationStatus;
use App\Enums\UserStatus;
use App\Enums\VendorStatus;
use App\Models\InternalNote;
use App\Models\Quotation;
use App\Models\QuotationFollowUp;
use App\Models\QuotationMessage;
use App\Models\QuotationVendorRequest;
use App\Models\User;
use App\Models\Vendor;
use App\Notifications\QuotationReminder;
use App\Support\Database\DatabaseContext;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class WorkspaceOperations
{
    public function __construct(
        private readonly QuotationAssignments $redaction,
        private readonly ContactInfoDetector $detector,
        private readonly DatabaseContext $context,
    ) {}

    public function send(
        User $actor,
        Quotation $quotation,
        MessageChannel $channel,
        string $body,
        ?int $vendorRequestId = null,
        ?int $relayFromId = null,
    ): QuotationMessage {
        Gate::forUser($actor)->authorize('relayMessages', $quotation);
        $body = $this->requiredText($body, 'body', 6000);

        return DB::transaction(function () use ($actor, $quotation, $channel, $body, $vendorRequestId, $relayFromId): QuotationMessage {
            $locked = $this->lockQuotation($quotation);
            Gate::forUser($actor)->authorize('relayMessages', $locked);

            $request = $channel === MessageChannel::Vendor
                ? $locked->vendorRequests()->whereKey($vendorRequestId)->firstOrFail()
                : null;
            if ($request !== null && $request->vendor?->status !== VendorStatus::Approved) {
                throw ValidationException::withMessages(['vendor_request_id' => 'This supplier is unavailable.']);
            }

            if ($relayFromId !== null) {
                $source = $locked->messages()->whereKey($relayFromId)->lockForUpdate()->firstOrFail();
                if ($source->channel === $channel || $source->sent_at === null
                    || ! in_array($source->moderation_status, [ModerationStatus::Clean, ModerationStatus::Cleared], true)) {
                    throw ValidationException::withMessages(['relay_from_id' => 'Choose a reviewed message from the other channel.']);
                }
            }

            $privateValues = [];
            foreach (Vendor::query()->whereIn('id', $locked->vendorRequests()->select('vendor_id'))->get() as $vendor) {
                foreach (Vendor::CONTACT_FIELDS as $field) {
                    $privateValues[] = (string) $vendor->getAttribute($field);
                }
            }
            $safe = $this->redaction->previewBrief($locked, $body, $privateValues);
            if (trim(str_replace('[Contact details removed]', '', $safe)) === '') {
                throw ValidationException::withMessages(['body' => 'Enter a message without contact details.']);
            }

            $message = new QuotationMessage;
            $message->forceFill([
                'quotation_id' => $locked->id,
                'channel' => $channel,
                'vendor_request_id' => $request?->id,
                'vendor_id' => $request?->vendor_id,
                'customer_id' => $channel === MessageChannel::Customer ? $locked->customer_id : null,
                'sender_id' => $actor->id,
                'sender_role' => 'staff',
                'relayed_from_id' => $relayFromId,
                'moderation_status' => ModerationStatus::Clean,
                'body' => $safe,
                'sent_at' => now(),
            ])->save();
            activity('quotation')->causedBy($actor)->performedOn($locked)
                ->event($relayFromId === null ? 'message_sent' : 'message_relayed')->log('Sent an admin-mediated quotation message');
            $this->notifyRecipient($locked, $request);

            return $message;
        });
    }

    public function receiveFromVendor(User $actor, int $requestId, string $body): QuotationMessage
    {
        abort_unless($actor->isVendor() && $actor->vendor_id !== null && $actor->isActive(), 403);

        return $this->context->asSystem(fn () => DB::transaction(function () use ($actor, $requestId, $body): QuotationMessage {
            $actor = User::query()->findOrFail($actor->id);
            abort_unless($actor->isVendor() && $actor->isActive() && $actor->vendorStatus() === VendorStatus::Approved, 403);
            $request = QuotationVendorRequest::query()->where('vendor_id', $actor->vendor_id)->findOrFail($requestId);
            $quotation = $request->quotation()->firstOrFail();
            $this->lockQuotation($quotation);

            return $this->receive($actor, $quotation, MessageChannel::Vendor, $body, $request->id);
        }));
    }

    /** @return Collection<int, QuotationMessage> */
    public function customerMessages(Quotation $quotation, User $actor): Collection
    {
        abort_unless($actor->isCustomer() && $actor->isActive() && $actor->id === $quotation->customer_id, 403);

        return $quotation->messages()->where('channel', MessageChannel::Customer)->where('customer_id', $actor->id)
            ->latest('id')->limit(50)->get(['id', 'sender_role', 'body', 'moderation_status', 'sent_at', 'created_at']);
    }

    public function receiveFromCustomer(User $actor, Quotation $quotation, string $body): QuotationMessage
    {
        abort_unless($actor->isCustomer() && $actor->isActive() && $actor->id === $quotation->customer_id, 403);

        return $this->context->asSystem(fn () => DB::transaction(function () use ($actor, $quotation, $body): QuotationMessage {
            $actor = User::query()->findOrFail($actor->id);
            $locked = $this->lockQuotation($quotation);
            abort_unless($actor->isCustomer() && $actor->isActive() && $actor->id === $locked->customer_id, 403);

            return $this->receive($actor, $locked, MessageChannel::Customer, $body);
        }));
    }

    public function schedule(
        User $actor,
        Quotation $quotation,
        int $ownerId,
        CarbonInterface $dueAt,
        FollowUpChannel $channel,
        ?string $note = null,
    ): QuotationFollowUp {
        Gate::forUser($actor)->authorize('create', QuotationFollowUp::class);
        Gate::forUser($actor)->authorize('view', $quotation);
        Validator::make(['note' => $note], ['note' => ['nullable', 'string', 'max:3000']])->validate();

        return DB::transaction(function () use ($actor, $quotation, $ownerId, $dueAt, $channel, $note): QuotationFollowUp {
            $locked = $this->lockQuotation($quotation);
            if ($locked->closed_at !== null || $dueAt->lte(now())) {
                throw ValidationException::withMessages(['due_at' => 'Choose a future date on an open quotation.']);
            }
            $owner = User::query()->findOrFail($ownerId);
            if (! $owner->isStaff() || ! $owner->isActive() || ! Gate::forUser($owner)->allows('viewAny', QuotationFollowUp::class)) {
                throw ValidationException::withMessages(['owner_id' => 'Choose an active staff member with follow-up access.']);
            }
            $followUp = $locked->followUps()->create([
                'owner_id' => $owner->id,
                'due_at' => $dueAt,
                'channel' => $channel,
                'note' => $note,
            ]);
            $this->syncNextFollowUp($locked);
            activity('quotation')->causedBy($actor)->performedOn($locked)->event('follow_up_scheduled')->log('Scheduled a quotation follow-up');

            return $followUp;
        });
    }

    public function complete(User $actor, Quotation $quotation, int $followUpId, string $outcome): QuotationFollowUp
    {
        Gate::forUser($actor)->authorize('view', $quotation);
        Gate::forUser($actor)->authorize('viewAny', QuotationFollowUp::class);
        $outcome = $this->requiredText($outcome, 'outcome', 3000);

        return DB::transaction(function () use ($actor, $quotation, $followUpId, $outcome): QuotationFollowUp {
            $locked = $this->lockQuotation($quotation);
            $followUp = $locked->followUps()->whereKey($followUpId)->lockForUpdate()->firstOrFail();
            Gate::forUser($actor)->authorize('update', $followUp);
            if ($followUp->completed_at !== null) {
                throw ValidationException::withMessages(['outcome' => 'This follow-up is already complete.']);
            }
            $followUp->forceFill(['completed_by' => $actor->id, 'completed_at' => now(), 'outcome' => $outcome])->save();
            $this->syncNextFollowUp($locked);
            activity('quotation')->causedBy($actor)->performedOn($locked)->event('follow_up_completed')->log('Completed a quotation follow-up');

            return $followUp;
        });
    }

    public function addNote(User $actor, Quotation $quotation, string $body, bool $isPinned = false): InternalNote
    {
        Gate::forUser($actor)->authorize('create', InternalNote::class);
        Gate::forUser($actor)->authorize('view', $quotation);
        $body = $this->requiredText($body, 'body', 6000);

        return InternalNote::query()->create([
            'notable_type' => $quotation->getMorphClass(),
            'notable_id' => $quotation->id,
            'author_id' => $actor->id,
            'body' => $body,
            'is_pinned' => $isPinned,
        ]);
    }

    private function lockQuotation(Quotation $quotation): Quotation
    {
        $locked = Quotation::query()->whereKey($quotation->id)->lockForUpdate()->firstOrFail();
        abort_if($locked->status === QuotationStatus::PendingVerification, 404);

        return $locked;
    }

    private function receive(User $actor, Quotation $quotation, MessageChannel $channel, string $body, ?int $requestId = null): QuotationMessage
    {
        $body = $this->requiredText($body, 'body', 6000);
        $hasContact = $this->detector->detect((string) preg_replace('/\R/u', ' ', $body)) !== [];

        $message = new QuotationMessage;
        $message->forceFill([
            'quotation_id' => $quotation->id,
            'channel' => $channel,
            'vendor_request_id' => $requestId,
            'vendor_id' => $channel === MessageChannel::Vendor ? $actor->vendor_id : null,
            'customer_id' => $channel === MessageChannel::Customer ? $actor->id : null,
            'sender_id' => $actor->id,
            'sender_role' => $channel->value,
            'moderation_status' => $hasContact ? ModerationStatus::Flagged : ModerationStatus::Clean,
            'body' => $body,
            'sent_at' => $hasContact ? null : now(),
        ])->save();

        if (! $hasContact && $quotation->owner_id !== null) {
            $owner = User::query()->where('account_type', AccountType::Staff)->where('status', UserStatus::Active)->find($quotation->owner_id);
            $owner?->notify(new QuotationReminder(
                'New quotation message',
                'A new message is available in the quotation workspace.',
                route('filament.admin.resources.quotations.view', $quotation->id),
            ));
        }

        return $message;
    }

    private function notifyRecipient(Quotation $quotation, ?QuotationVendorRequest $request): void
    {
        $notification = fn (string $url): QuotationReminder => new QuotationReminder(
            'New message from the marketplace',
            'You have a new message about quotation '.$quotation->code.'. Open your quotation to view it.',
            $url,
        );
        if ($request !== null) {
            User::query()->where('account_type', AccountType::Vendor)->where('status', UserStatus::Active)
                ->where('vendor_id', $request->vendor_id)
                ->eachById(fn (User $user) => $user->notify($notification(route('filament.vendor.resources.quotation-briefs.view', $request->id))));

            return;
        }

        $customer = User::query()->where('account_type', AccountType::Customer)->where('status', UserStatus::Active)->find($quotation->customer_id);
        if ($customer !== null) {
            $customer->notify($notification($customer->is_guest
                ? route('storefront.quote.track')
                : route('storefront.quotations.show', $quotation->code)));
        }
    }

    private function syncNextFollowUp(Quotation $quotation): void
    {
        $nextDue = $quotation->followUps()->whereNull('completed_at')->min('due_at');
        $quotation->forceFill(['next_follow_up_at' => $nextDue])->save();
    }

    private function requiredText(string $value, string $field, int $maximum): string
    {
        $value = trim($value);
        Validator::make([$field => $value], [$field => ['required', 'string', 'max:'.$maximum]])->validate();

        return $value;
    }
}

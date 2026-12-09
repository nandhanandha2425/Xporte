<?php

namespace App\Domain\Quotations;

use App\Enums\DbActor;
use App\Enums\OfferStatus;
use App\Enums\QuotationStatus;
use App\Enums\VendorRequestStatus;
use App\Enums\VendorStatus;
use App\Models\Quotation;
use App\Models\QuotationOffer;
use App\Models\User;
use App\Support\Database\DatabaseContext;
use App\Support\Database\SequenceGenerator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class QuotationWorkflow
{
    public function __construct(
        private readonly DatabaseContext $context,
        private readonly OfferingEligibility $eligibility,
        private readonly SequenceGenerator $sequences,
    ) {}

    /** Activate a pending submission after the caller verifies email ownership. */
    public function activate(Quotation $quotation, User $customer, ?int $expectedVersion = null): Quotation
    {
        return $this->context->asSystem(fn () => DB::transaction(function () use ($quotation, $customer, $expectedVersion): Quotation {
            $locked = $this->lock($quotation, $expectedVersion);
            $owner = User::query()->whereKey($customer->id)->lockForUpdate()->firstOrFail();
            abort_unless($owner->isActive() && $owner->isCustomer() && $owner->email_verified_at !== null, 403);
            abort_unless(Str::lower($owner->email) === Str::lower($locked->contact_email), 403);
            abort_unless($locked->customer_id === null || $locked->customer_id === $owner->id, 403);
            if ($locked->status !== QuotationStatus::PendingVerification) {
                throw new ConflictHttpException('This quotation has already been verified.');
            }

            $locked->forceFill([
                'code' => 'QT-'.$this->sequences->next('quotation_code_seq'),
                'customer_id' => $owner->id,
                'verified_at' => now(),
            ]);
            $this->record($locked, QuotationStatus::New, $owner, null);

            // A composite foreign key cascades a change of an existing customer id, but SQL null never joins the key.
            $locked->items()->whereNull('customer_id')->update(['customer_id' => $owner->id]);
            $locked->media()->whereNull('customer_id')->update(['customer_id' => $owner->id]);

            return $locked;
        }));
    }

    /**
     * Persist the status and its related offer/closure effects atomically. The caller verifies any guest tracking
     * challenge and creates the assignment, response or rendered offer in the same transaction before advancing.
     */
    public function transition(
        Quotation $quotation,
        QuotationStatus $to,
        ?User $actor = null,
        ?string $reason = null,
        ?int $expectedVersion = null,
        ?QuotationOffer $offer = null,
    ): Quotation {
        abort_if($actor === null && $this->context->actor() !== DbActor::System, 403);
        $reason = filled($reason) ? trim((string) $reason) : null;
        if ($reason !== null && mb_strlen($reason) > 500) {
            throw ValidationException::withMessages(['reason' => 'Use 500 characters or fewer.']);
        }

        return $this->context->asSystem(fn () => DB::transaction(function () use ($quotation, $to, $actor, $reason, $expectedVersion, $offer): Quotation {
            $locked = $this->lock($quotation, $expectedVersion);
            $this->authorize($locked, $to, $actor);
            if (! $this->allows($locked->status, $to)) {
                throw ValidationException::withMessages(['status' => 'The quotation cannot move to '.$to->getLabel().' from its current status.']);
            }

            $changes = $this->applyTransition($locked, $to, $actor, $offer);
            $locked->forceFill($changes);

            if (in_array($to, [QuotationStatus::Cancelled, QuotationStatus::Completed, QuotationStatus::Rejected], true)) {
                $this->close($locked, $to, $actor?->isCustomer() ? $reason : null);
            }

            $this->record($locked, $to, $actor, $reason);

            return $locked;
        }));
    }

    public function allows(QuotationStatus $from, QuotationStatus $to): bool
    {
        if ($to === QuotationStatus::Cancelled) {
            return ! in_array($from, [QuotationStatus::PendingVerification, QuotationStatus::Rejected, QuotationStatus::Completed, QuotationStatus::Cancelled], true);
        }

        return in_array($to, match ($from) {
            QuotationStatus::PendingVerification => [QuotationStatus::New],
            QuotationStatus::New => [QuotationStatus::UnderReview],
            QuotationStatus::UnderReview => [QuotationStatus::AssignedToVendor, QuotationStatus::QuoteSent],
            QuotationStatus::AssignedToVendor => [QuotationStatus::VendorResponded],
            QuotationStatus::VendorResponded, QuotationStatus::Expired => [QuotationStatus::QuoteSent],
            QuotationStatus::QuoteSent => [QuotationStatus::Negotiation, QuotationStatus::Accepted, QuotationStatus::Rejected, QuotationStatus::Expired],
            QuotationStatus::Negotiation => [QuotationStatus::AssignedToVendor, QuotationStatus::QuoteSent, QuotationStatus::Expired],
            QuotationStatus::Accepted => [QuotationStatus::Completed],
            default => [],
        }, true);
    }

    private function lock(Quotation $quotation, ?int $expectedVersion): Quotation
    {
        $locked = Quotation::query()->whereKey($quotation->id)->lockForUpdate()->firstOrFail();
        if ($locked->lock_version !== ($expectedVersion ?? $quotation->lock_version ?? 0)) {
            throw new ConflictHttpException('Updated by someone else — refresh');
        }

        return $locked;
    }

    private function authorize(Quotation $quotation, QuotationStatus $to, ?User $actor): void
    {
        if ($actor === null) {
            abort_unless($to === QuotationStatus::Expired, 403);

            return;
        }

        $current = User::query()->findOrFail($actor->id);
        abort_unless($current->isActive(), 403);
        if ($current->isStaff()) {
            $ability = match ($to) {
                QuotationStatus::UnderReview => 'update',
                QuotationStatus::AssignedToVendor => 'assign',
                QuotationStatus::VendorResponded => 'enterResponse',
                QuotationStatus::QuoteSent => 'sendOffer',
                QuotationStatus::Negotiation, QuotationStatus::Accepted, QuotationStatus::Rejected => 'recordDecision',
                QuotationStatus::Completed, QuotationStatus::Cancelled => 'close',
                default => abort(403),
            };
            Gate::forUser($current)->authorize($ability, $quotation);

            return;
        }

        if ($current->isVendor()) {
            abort_unless($to === QuotationStatus::VendorResponded && $current->vendorStatus() === VendorStatus::Approved
                && $quotation->vendorRequests()->where('vendor_id', $current->vendor_id)->where('status', VendorRequestStatus::Responded)->exists(), 403);

            return;
        }

        abort_unless($current->isCustomer() && $current->id === $quotation->customer_id, 403);
        abort_unless(in_array($to, [QuotationStatus::Negotiation, QuotationStatus::Accepted, QuotationStatus::Rejected, QuotationStatus::Cancelled], true), 403);
        abort_if($to === QuotationStatus::Cancelled && $quotation->status === QuotationStatus::Accepted, 403);
    }

    /** @return array<string, mixed> */
    private function applyTransition(Quotation $quotation, QuotationStatus $to, ?User $actor, ?QuotationOffer $offer): array
    {
        $requiredRequestState = match ($to) {
            QuotationStatus::AssignedToVendor => [VendorRequestStatus::Pending, VendorRequestStatus::Overdue],
            QuotationStatus::VendorResponded => [VendorRequestStatus::Responded],
            default => [],
        };
        if ($requiredRequestState !== [] && ! $quotation->vendorRequests()->whereIn('status', $requiredRequestState)->exists()) {
            throw ValidationException::withMessages(['status' => 'Save the corresponding supplier assignment or response before advancing the quotation.']);
        }

        if ($to === QuotationStatus::QuoteSent) {
            $this->sendOffer($quotation, $offer, $actor);

            return [];
        }

        if (! in_array($to, [QuotationStatus::Accepted, QuotationStatus::Rejected, QuotationStatus::Negotiation, QuotationStatus::Expired], true)) {
            return [];
        }

        $sent = $quotation->offers()->where('status', OfferStatus::Sent)->lockForUpdate()->first();
        if ($sent === null || ($offer !== null && $sent->id !== $offer->id)) {
            throw new ConflictHttpException('The current offer changed. Refresh the quotation before continuing.');
        }
        $expired = $sent->valid_until === null || $sent->valid_until->isBefore(today());
        if ($to === QuotationStatus::Expired) {
            if (! $expired) {
                throw ValidationException::withMessages(['offer' => 'The current offer is still valid.']);
            }
            $this->recordOfferStatus($sent, OfferStatus::Expired, 'expired_at');

            return [];
        }
        if ($expired) {
            throw ValidationException::withMessages(['offer' => 'This offer has expired. Ask the marketplace to prepare a new quotation.']);
        }
        if ($to === QuotationStatus::Negotiation) {
            return [];
        }

        if ($to === QuotationStatus::Accepted) {
            $this->eligibility->forAcceptance($quotation, $sent);
            $this->recordOfferStatus($sent, OfferStatus::Accepted, 'accepted_at', responded: true);

            return ['accepted_offer_id' => $sent->id];
        }

        $this->recordOfferStatus($sent, OfferStatus::Rejected, 'rejected_at', responded: true);

        return [];
    }

    private function sendOffer(Quotation $quotation, ?QuotationOffer $offer, ?User $actor): void
    {
        $latest = $quotation->offers()->orderByDesc('revision')->lockForUpdate()->first();
        if ($offer === null || $latest === null || $latest->id !== $offer->id || $latest->status !== OfferStatus::Draft
            || $latest->lock_version !== $offer->lock_version) {
            throw new ConflictHttpException('The draft offer changed. Refresh the quotation before sending.');
        }
        if ($latest->valid_until === null || ! $latest->valid_until->isAfter(today())) {
            throw ValidationException::withMessages(['offer' => 'Choose a future validity date before sending the offer.']);
        }
        if ($latest->pdf_media_id === null || $latest->pdf_sha256 === null) {
            throw ValidationException::withMessages(['offer' => 'Generate the quotation PDF before sending.']);
        }

        foreach ($this->eligibility->forSending($latest) as $override) {
            activity('quotation')->performedOn($latest)->causedBy($actor)->event('offer_moq_override')
                ->withProperties($override)->log('Approved an offer line below the minimum order quantity');
        }

        $quotation->offers()->where('status', OfferStatus::Sent)->update([
            'status' => OfferStatus::Superseded,
            'superseded_at' => now(),
            'lock_version' => DB::raw('lock_version + 1'),
        ]);
        $latest->forceFill(['sent_by' => $actor?->id]);
        $this->recordOfferStatus($latest, OfferStatus::Sent, 'sent_at');
    }

    private function recordOfferStatus(QuotationOffer $offer, OfferStatus $status, string $timestamp, bool $responded = false): void
    {
        $offer->forceFill([
            'status' => $status,
            $timestamp => now(),
            'lock_version' => $offer->lock_version + 1,
            ...($responded ? ['responded_at' => now()] : []),
        ])->save();
    }

    private function close(Quotation $quotation, QuotationStatus $to, ?string $customerReason): void
    {
        $quotation->forceFill(['closed_at' => now(), 'close_reason' => $customerReason]);
        $quotation->vendorRequests()->whereIn('status', [VendorRequestStatus::Pending, VendorRequestStatus::Overdue])->update([
            'status' => VendorRequestStatus::Withdrawn,
            'withdrawn_at' => now(),
            'withdraw_reason' => 'The quotation is closed.',
            'lock_version' => DB::raw('lock_version + 1'),
        ]);
        $quotation->trackingTokens()->whereNull('revoked_at')->update([
            'revoked_at' => now(),
            'revoked_reason' => 'quotation_closed',
        ]);
        if ($to === QuotationStatus::Cancelled) {
            $quotation->offers()->where('status', OfferStatus::Sent)->update([
                'status' => OfferStatus::Withdrawn,
                'withdrawn_at' => now(),
                'lock_version' => DB::raw('lock_version + 1'),
            ]);
        }
    }

    private function record(Quotation $quotation, QuotationStatus $to, ?User $actor, ?string $reason): void
    {
        $from = $quotation->status;
        $quotation->forceFill(['status' => $to, 'lock_version' => $quotation->lock_version + 1])->save();
        $quotation->statusHistory()->create([
            'customer_id' => $quotation->customer_id,
            'from_status' => $from,
            'to_status' => $to,
            'actor_id' => $actor?->id,
            'reason' => $actor?->isCustomer() ? $reason : null,
            'customer_visible' => true,
        ]);

        if ($reason !== null && $actor !== null && ! $actor->isCustomer()) {
            activity('quotation')->performedOn($quotation)->causedBy($actor)
                ->withProperties(['from' => $from->value, 'to' => $to->value, 'reason' => $reason])
                ->event('status_changed')->log('Changed quotation status');
        }
    }
}

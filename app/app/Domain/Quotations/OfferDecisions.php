<?php

namespace App\Domain\Quotations;

use App\Enums\QuotationStatus;
use App\Models\Quotation;
use App\Models\QuotationOffer;
use App\Models\User;
use App\Support\Database\DatabaseContext;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class OfferDecisions
{
    public function __construct(
        private readonly DatabaseContext $context,
        private readonly QuotationIdempotency $idempotency,
        private readonly QuotationWorkflow $workflow,
    ) {}

    public function record(
        User $actor,
        Quotation $quotation,
        QuotationOffer $offer,
        QuotationStatus $decision,
        string $key,
        ?string $reason = null,
    ): Quotation {
        abort_unless($offer->quotation_id === $quotation->id, 404);
        if (! in_array($decision, [QuotationStatus::Accepted, QuotationStatus::Rejected, QuotationStatus::Negotiation], true)) {
            throw ValidationException::withMessages(['decision' => 'Select a quotation decision.']);
        }
        if ($actor->isStaff()) {
            Gate::forUser($actor)->authorize('recordDecision', $quotation);
        } else {
            abort_unless($actor->isActive() && $actor->isCustomer() && $actor->id === $quotation->customer_id && $actor->hasVerifiedEmail(), 404);
        }

        $hash = hash('sha256', json_encode([$quotation->id, $offer->id, $decision->value, $reason], JSON_THROW_ON_ERROR));
        $this->idempotency->run('user:'.$actor->id, 'offer-decision', $key, $hash, function () use ($actor, $quotation, $offer, $decision, $reason): array {
            $updated = $this->workflow->transition($quotation, $decision, $actor, $reason, offer: $offer);

            return ['quotation_id' => $updated->id];
        });

        return $this->context->asSystem(fn () => $quotation->refresh());
    }
}

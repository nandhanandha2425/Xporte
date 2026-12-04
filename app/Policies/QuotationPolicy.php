<?php

namespace App\Policies;

use App\Auth\Permissions as P;
use App\Enums\QuotationStatus;
use App\Models\Quotation;
use App\Models\User;

/** Quotations. Customers see their own verified quotations; vendors never see quotations, only briefs. */
class QuotationPolicy extends Policy
{
    public static function staffAbilities(): array
    {
        return [
            'viewAny' => P::QUOTATIONS_VIEW,
            'view' => P::QUOTATIONS_VIEW,
            'create' => P::QUOTATIONS_CREATE,
            'update' => P::QUOTATIONS_UPDATE,
            'assign' => P::QUOTATIONS_ASSIGN,
            'manageDeadlines' => P::QUOTATIONS_MANAGE_DEADLINES,
            'enterResponse' => P::QUOTATIONS_ENTER_RESPONSE,
            'buildOffer' => P::QUOTATIONS_BUILD_OFFER,
            'sendOffer' => P::QUOTATIONS_SEND_OFFER,
            'overrideRules' => P::QUOTATIONS_OVERRIDE_RULES,
            'overrideTax' => P::QUOTATIONS_OVERRIDE_TAX,
            'recordDecision' => P::QUOTATIONS_RECORD_DECISION,
            'close' => P::QUOTATIONS_CLOSE,
            'relayMessages' => P::QUOTATIONS_RELAY_MESSAGES,
            'downloadPdf' => P::QUOTATIONS_DOWNLOAD_PDF,
            'markSpam' => P::QUOTATIONS_MARK_SPAM,
            'viewContact' => P::CUSTOMERS_VIEW_CONTACT,
        ];
    }

    public function viewAny(User $user): bool
    {
        return $this->staffMay($user, 'viewAny');
    }

    public function view(User $user, Quotation $quotation): bool
    {
        return $this->staffMay($user, 'view')
            || ($quotation->status !== QuotationStatus::PendingVerification && $this->ownsCustomerRecord($user, $quotation->customer_id));
    }

    public function create(User $user): bool
    {
        return $this->staffMay($user, 'create');
    }

    public function update(User $user, Quotation $quotation): bool
    {
        return $this->staffMay($user, 'update');
    }

    public function assign(User $user, Quotation $quotation): bool
    {
        return $this->staffMay($user, 'assign');
    }

    public function manageDeadlines(User $user, Quotation $quotation): bool
    {
        return $this->staffMay($user, 'manageDeadlines');
    }

    public function enterResponse(User $user, Quotation $quotation): bool
    {
        return $this->staffMay($user, 'enterResponse');
    }

    public function buildOffer(User $user, Quotation $quotation): bool
    {
        return $this->staffMay($user, 'buildOffer');
    }

    public function sendOffer(User $user, Quotation $quotation): bool
    {
        return $this->staffMay($user, 'sendOffer');
    }

    public function overrideRules(User $user, Quotation $quotation): bool
    {
        return $this->staffMay($user, 'overrideRules');
    }

    public function overrideTax(User $user, Quotation $quotation): bool
    {
        return $this->staffMay($user, 'overrideTax');
    }

    public function recordDecision(User $user, Quotation $quotation): bool
    {
        return $this->staffMay($user, 'recordDecision');
    }

    public function close(User $user, Quotation $quotation): bool
    {
        return $this->staffMay($user, 'close');
    }

    public function relayMessages(User $user, Quotation $quotation): bool
    {
        return $this->staffMay($user, 'relayMessages');
    }

    public function downloadPdf(User $user, Quotation $quotation): bool
    {
        return $this->staffMay($user, 'downloadPdf') || $this->ownsCustomerRecord($user, $quotation->customer_id);
    }

    public function markSpam(User $user, Quotation $quotation): bool
    {
        return $this->staffMay($user, 'markSpam');
    }

    public function viewContact(User $user, Quotation $quotation): bool
    {
        return $this->staffMay($user, 'viewContact');
    }

    public function delete(User $user, Quotation $quotation): bool
    {
        return false;
    }
}

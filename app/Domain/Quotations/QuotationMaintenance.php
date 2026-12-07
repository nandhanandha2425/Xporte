<?php

namespace App\Domain\Quotations;

use App\Enums\OfferStatus;
use App\Enums\QuotationStatus;
use App\Enums\UserStatus;
use App\Enums\VendorRequestStatus;
use App\Enums\VendorStatus;
use App\Filament\Admin\Resources\QuotationResource;
use App\Filament\Vendor\Resources\QuotationBriefResource;
use App\Models\EmailOtp;
use App\Models\Quotation;
use App\Models\QuotationFollowUp;
use App\Models\QuotationOffer;
use App\Models\QuotationVendorRequest;
use App\Models\User;
use App\Notifications\QuotationReminder;
use App\Settings\QuotationSettings;
use App\Support\Database\DatabaseContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

final class QuotationMaintenance
{
    private const array EXPIRABLE = [QuotationStatus::QuoteSent, QuotationStatus::Negotiation];

    public function __construct(
        private readonly DatabaseContext $context,
        private readonly QuotationSettings $settings,
        private readonly QuotationWorkflow $workflow,
    ) {}

    public function deadlines(): void
    {
        $now = now()->toImmutable();
        $remindBefore = $now->addHours($this->settings->vendor_reminder_hours);

        $this->context->asSystem(fn () => QuotationVendorRequest::query()
            ->whereIn('status', [VendorRequestStatus::Pending, VendorRequestStatus::Overdue])
            ->where('respond_by', '<=', $remindBefore)
            ->where(fn ($query) => $query->where(fn ($query) => $query->where('respond_by', '>', $now)->whereNull('reminded_at'))
                ->orWhere(fn ($query) => $query->where('respond_by', '<=', $now)->whereNull('overdue_notified_at')))
            ->eachById(function (QuotationVendorRequest $candidate) use ($now, $remindBefore): void {
                DB::transaction(function () use ($candidate, $now, $remindBefore): void {
                    $quotation = Quotation::query()->lockForUpdate()->find($candidate->quotation_id);
                    if ($quotation === null || $quotation->closed_at !== null) {
                        return;
                    }
                    $request = $quotation->vendorRequests()->lockForUpdate()->find($candidate->id);
                    if ($request === null || ! in_array($request->status, [VendorRequestStatus::Pending, VendorRequestStatus::Overdue], true)
                        || $request->respond_by->gt($remindBefore)) {
                        return;
                    }
                    $overdue = $request->respond_by->lte($now);
                    if (($overdue && $request->overdue_notified_at !== null) || (! $overdue && $request->reminded_at !== null)) {
                        return;
                    }

                    if ($overdue) {
                        $request->forceFill([
                            'status' => VendorRequestStatus::Overdue,
                            'overdue_notified_at' => $now,
                            'lock_version' => $request->lock_version + 1,
                        ])->save();
                    } else {
                        $request->forceFill(['reminded_at' => $now])->save();
                    }

                    $subject = $overdue ? 'Supplier response overdue' : 'Supplier response due soon';
                    $message = 'Quotation '.$request->quotation_code.' has a supplier response deadline of '.$request->respond_by->format('d M Y, H:i T').'.';
                    $vendor = $request->vendor;
                    if ($vendor?->status === VendorStatus::Approved) {
                        Notification::send($vendor->users()->where('status', UserStatus::Active)->get(), new QuotationReminder(
                            $subject, $message, QuotationBriefResource::getUrl('view', ['record' => $request->id], panel: 'vendor'),
                        ));
                    }
                    $owner = $quotation->owner;
                    if ($overdue && $owner?->isActive() && $owner->isStaff()) {
                        $owner->notify(new QuotationReminder($subject, $message, QuotationResource::getUrl('view', ['record' => $quotation], panel: 'admin')));
                    }
                });
            }));
    }

    public function followUps(): void
    {
        $now = now()->toImmutable();

        $this->context->asSystem(fn () => QuotationFollowUp::query()
            ->where('due_at', '<=', $now)->whereNull('completed_at')->whereNull('notified_at')->whereNotNull('owner_id')
            ->eachById(function (QuotationFollowUp $candidate) use ($now): void {
                DB::transaction(function () use ($candidate, $now): void {
                    $quotation = Quotation::query()->lockForUpdate()->find($candidate->quotation_id);
                    $followUp = $quotation?->followUps()->lockForUpdate()->find($candidate->id);
                    $owner = $followUp?->owner;
                    if ($quotation === null || $followUp === null || $followUp->due_at->gt($now)
                        || $followUp->completed_at !== null || $followUp->notified_at !== null
                        || $owner === null || ! $owner->isActive() || ! $owner->isStaff()) {
                        return;
                    }

                    $followUp->forceFill(['notified_at' => $now])->save();
                    $owner->notify(new QuotationReminder(
                        'Quotation follow-up due', 'Your follow-up for '.$quotation->code.' is due.',
                        QuotationResource::getUrl('view', ['record' => $quotation], panel: 'admin'),
                    ));
                });
            }));
    }

    public function offers(): void
    {
        $today = today()->toImmutable();
        $remindBy = $today->addDays($this->settings->offer_expiry_reminder_days);

        $this->context->asSystem(fn () => QuotationOffer::query()
            ->where('status', OfferStatus::Sent)
            ->whereHas('quotation', fn ($quote) => $quote->whereIn('status', self::EXPIRABLE))
            ->where(fn ($query) => $query->whereNull('valid_until')->orWhere('valid_until', '<', $today->toDateString())
                ->orWhere(fn ($query) => $query->where('valid_until', '<=', $remindBy->toDateString())->whereNull('expiry_reminded_at')))
            ->eachById(function (QuotationOffer $candidate) use ($today, $remindBy): void {
                DB::transaction(function () use ($candidate, $today, $remindBy): void {
                    $quotation = Quotation::query()->lockForUpdate()->find($candidate->quotation_id);
                    if ($quotation === null || ! in_array($quotation->status, self::EXPIRABLE, true)) {
                        return;
                    }
                    $offer = $quotation->offers()->lockForUpdate()->find($candidate->id);
                    if ($offer === null || $offer->status !== OfferStatus::Sent) {
                        return;
                    }

                    $validUntil = $offer->valid_until;
                    if ($validUntil === null || $validUntil->lt($today)) {
                        $this->workflow->transition($quotation, QuotationStatus::Expired, offer: $offer);
                        $this->notifyCustomer($quotation, 'Quotation offer expired', 'Offer '.$offer->number.' has expired. Contact the marketplace if you would like a revised offer.');
                    } elseif ($validUntil->lte($remindBy) && $offer->expiry_reminded_at === null) {
                        $offer->forceFill(['expiry_reminded_at' => now()])->save();
                        $this->notifyCustomer($quotation, 'Quotation offer expiring soon', 'Offer '.$offer->number.' is valid through '.$validUntil->format('d M Y').'.');
                    }
                });
            }));
    }

    public function retention(): void
    {
        $pendingBefore = now()->subHours($this->settings->unverified_retention_hours);
        $ipBefore = now()->subDays($this->settings->ip_hash_retention_days);

        $this->context->asSystem(function () use ($pendingBefore, $ipBefore): void {
            $pending = Quotation::query()->where('status', QuotationStatus::PendingVerification)->where('created_at', '<=', $pendingBefore);
            $pending->eachById(function (Quotation $candidate) use ($pending): void {
                DB::transaction(function () use ($candidate, $pending): void {
                    $quotation = (clone $pending)->lockForUpdate()->find($candidate->id);
                    if ($quotation === null) {
                        return;
                    }
                    EmailOtp::query()->whereMorphedTo('subject', $quotation)->delete();
                    $quotation->delete();
                });
            });

            Quotation::query()->whereNotNull('ip_hash')->where('created_at', '<=', $ipBefore)->toBase()->update(['ip_hash' => null]);
            EmailOtp::query()->whereNotNull('ip_hash')->where('last_sent_at', '<=', $ipBefore)->toBase()->update(['ip_hash' => null]);
        });
    }

    private function notifyCustomer(Quotation $quotation, string $subject, string $message): void
    {
        $customer = $quotation->customer;
        if (! $customer instanceof User || ! $customer->isActive()) {
            return;
        }
        $url = $customer->is_guest ? null : route('storefront.quotations.show', ['code' => $quotation->code]);
        $customer->notify(new QuotationReminder($subject, $message, $url));
    }
}

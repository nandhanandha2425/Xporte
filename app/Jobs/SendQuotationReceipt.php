<?php

namespace App\Jobs;

use App\Domain\Quotations\GuestTracking;
use App\Models\Quotation;
use App\Models\User;
use App\Notifications\QuotationReceived;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Password;

final class SendQuotationReceipt implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly int $quotationId, public readonly bool $guestSubmission) {}

    public function handle(GuestTracking $tracking): void
    {
        $quotation = Quotation::query()->with('customer')->find($this->quotationId);
        $customer = $quotation?->customer;

        if (! $quotation instanceof Quotation || $quotation->code === null || ! $customer instanceof User || ! $customer->isActive()) {
            return;
        }

        $link = $this->guestSubmission ? $tracking->issue($quotation) : null;
        $setup = $customer->is_guest ? route('password.reset', ['token' => Password::broker()->createToken($customer), 'email' => $customer->email]) : null;

        $customer->notify(new QuotationReceived($quotation->code, $link, $setup));
    }
}

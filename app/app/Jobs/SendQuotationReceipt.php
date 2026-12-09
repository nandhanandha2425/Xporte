<?php

namespace App\Jobs;

use App\Domain\Quotations\GuestTracking;
use App\Models\Quotation;
use App\Models\User;
use App\Notifications\QuotationReceived;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Password;

final class SendQuotationReceipt implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public int $backoff = 30;

    public int $timeout = 60;

    public int $uniqueFor = 300;

    public function __construct(public readonly int $quotationId, public readonly bool $guestSubmission) {}

    public function uniqueId(): string
    {
        return $this->quotationId.':'.($this->guestSubmission ? '1' : '0');
    }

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

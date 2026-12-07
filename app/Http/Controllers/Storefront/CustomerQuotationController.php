<?php

namespace App\Http\Controllers\Storefront;

use App\Domain\Quotations\WorkspaceOperations;
use App\Enums\OfferStatus;
use App\Enums\QuotationStatus;
use App\Models\Quotation;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

final class CustomerQuotationController
{
    public function index(Request $request): View
    {
        $customer = $this->customer($request);
        $quotes = Quotation::query()->where('customer_id', $customer->id)
            ->where('status', '<>', QuotationStatus::PendingVerification)->latest('created_at')->latest('id')
            ->paginate(15, ['code', 'status', 'created_at']);

        return view('storefront.quote.customer-index', compact('quotes'));
    }

    public function show(Request $request, string $code, WorkspaceOperations $workspace): View
    {
        $customer = $this->customer($request);
        $quote = Quotation::query()->where('customer_id', $customer->id)->where('code', $code)->firstOrFail(['id', 'code', 'customer_id', 'status', 'created_at']);
        $items = $quote->items()->orderBy('sort_order')->get(['product_name', 'offering_type', 'quantity', 'unit']);
        $offers = $quote->offers()->where('status', '<>', OfferStatus::Draft)->latest('revision')
            ->get(['number', 'status', 'grand_total', 'currency', 'valid_until', 'sent_at']);

        $messages = $workspace->customerMessages($quote, $customer);

        return view('storefront.quote.customer-show', compact('quote', 'items', 'offers', 'messages'));
    }

    private function customer(Request $request): User
    {
        $customer = $request->user();
        abort_unless($customer instanceof User && $customer->isActive() && $customer->isCustomer(), 403);

        return $customer;
    }
}

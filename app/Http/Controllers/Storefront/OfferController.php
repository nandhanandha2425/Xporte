<?php

namespace App\Http\Controllers\Storefront;

use App\Auth\Permissions;
use App\Domain\Quotations\OfferDecisions;
use App\Domain\Quotations\OfferDelivery;
use App\Enums\QuotationStatus;
use App\Models\Quotation;
use App\Models\QuotationOffer;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class OfferController
{
    public function download(Request $request, string $number, OfferDelivery $delivery): StreamedResponse
    {
        $viewer = $request->user();
        abort_unless($viewer instanceof User, 403);
        if ($viewer->isStaff()) {
            abort_unless(Gate::forUser($viewer)->allows(Permissions::QUOTATIONS_DOWNLOAD_PDF), 403);
        }
        $offer = QuotationOffer::query()->where('number', $number)->whereNotNull('sent_at')->firstOrFail();

        return $delivery->download($offer, $viewer);
    }

    public function preview(Request $request, string $number, OfferDelivery $delivery): Response
    {
        $staff = $request->user();
        abort_unless($staff instanceof User && $staff->isStaff(), 404);
        abort_unless(Gate::forUser($staff)->allows(Permissions::QUOTATIONS_BUILD_OFFER), 403);
        $offer = QuotationOffer::query()->where('number', $number)->firstOrFail();

        return response($delivery->preview($offer, $staff), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="draft-'.$offer->number.'.pdf"',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ]);
    }

    public function verify(string $token, OfferDelivery $delivery): View
    {
        $offer = $delivery->authenticity($token);
        abort_if($offer === null, 404);

        return view('storefront.quote.public-verification', compact('offer'));
    }

    public function decide(Request $request, string $code, string $number, OfferDecisions $decisions): RedirectResponse
    {
        $buyer = $request->user();
        abort_unless($buyer instanceof User, 403);
        $quote = Quotation::query()->where('customer_id', $buyer->id)->where('code', $code)->firstOrFail();
        $offer = $quote->offers()->where('number', $number)->whereNotNull('sent_at')->firstOrFail();
        $data = $request->validate([
            'decision' => ['required', Rule::in(['accepted', 'rejected', 'negotiation'])],
            'key' => ['required', 'uuid'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);
        $decisions->record($buyer, $quote, $offer, QuotationStatus::from($data['decision']), $data['key'], $data['reason'] ?? null);

        return to_route('storefront.quotations.show', ['code' => $code])->with('status', 'Your response was recorded.');
    }
}

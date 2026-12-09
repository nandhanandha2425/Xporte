<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <meta name="referrer" content="no-referrer">
    <title>Track quotation · {{ config('app.name') }}</title>
    @vite('resources/css/app.css')
    <script src="{{ asset('js/quotation-tracking.js') }}" defer></script>
</head>
<body class="min-h-screen bg-slate-50 font-sans text-slate-900 antialiased">
    <main class="mx-auto max-w-3xl px-4 py-8 sm:px-6 sm:py-14">
        <a href="{{ route('home') }}" class="inline-flex min-h-11 items-center font-semibold text-brand-800 hover:underline">{{ config('app.name') }}</a>
        <div id="quotation-tracking" data-exchange-url="{{ route('storefront.quote.track.exchange', absolute: false) }}"
             data-tracking-url="{{ route('storefront.quote.track', absolute: false) }}" data-csrf="{{ csrf_token() }}"
             class="mt-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-8">
            <h1 class="text-3xl font-semibold tracking-tight text-slate-950">Track your quotation</h1>
            <p id="tracking-message" role="status" class="mt-3 text-sm text-slate-700"
                @if (! session()->has('tracking_error') && ! session()->has('tracking_status')) hidden @endif>
                {{ session('tracking_error') ?? session('tracking_status') }}
            </p>

            @if ($quotation)
                <dl class="mt-6 grid grid-cols-2 gap-4 rounded-xl bg-slate-50 p-4">
                    <div>
                        <dt class="text-xs font-semibold text-slate-600">Quotation number</dt>
                        <dd class="mt-1 font-semibold text-slate-950">{{ $quotation->code }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-semibold text-slate-600">Status</dt>
                        <dd class="mt-1 font-semibold text-slate-950">{{ $quotation->status->getLabel() }}</dd>
                    </div>
                </dl>

                @if ($quotation->items->isNotEmpty())
                    <h2 class="mt-6 text-lg font-semibold">Requested products</h2>
                    <ul class="mt-2 divide-y divide-slate-200 rounded-xl border border-slate-200">
                        @foreach ($quotation->items as $item)
                            <li class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 p-3 text-sm">
                                <span class="font-medium text-slate-950">{{ $item->product_name }}</span>
                                <span class="text-slate-700">{{ \App\Support\Storefront\Formats::quantity($item->quantity, $item->unit) }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif

                @if ($offer)
                    <section aria-labelledby="tracking-offer-heading" class="mt-6 rounded-xl border border-slate-200 p-4 sm:p-5">
                        <h2 id="tracking-offer-heading" class="text-lg font-semibold text-slate-950">Quotation offer {{ $offer->number }}</h2>
                        <p class="mt-2 text-sm text-slate-700">{{ $offer->status->getLabel() }} · {{ \App\Support\Storefront\Formats::money($offer->grand_total) }}
                            @if ($offer->valid_until) · Valid through {{ $offer->valid_until->format('j F Y') }} @endif
                        </p>
                        @if ($offer->pdf_media_id)
                            <a href="{{ route('storefront.quote.track.offers.pdf', ['offer' => $offer->id]) }}"
                                class="mt-3 inline-flex min-h-11 items-center rounded-lg border border-slate-300 px-3 text-sm font-semibold text-slate-800 hover:bg-slate-50">Download quotation PDF</a>
                        @endif

                        @if ($canDecide && $pendingDecision)
                            <form method="POST" action="{{ route('storefront.quote.track.offers.decision.verify', ['offer' => $offer->id]) }}" class="mt-4 max-w-md space-y-3">
                                @csrf
                                <label for="tracking-offer-code" class="storefront-field-label">
                                    Verification code
                                    <input id="tracking-offer-code" name="verification_code" required type="text" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" class="storefront-input">
                                </label>
                                <button type="submit" class="inline-flex min-h-11 items-center rounded-xl bg-brand-700 px-4 text-sm font-semibold text-white hover:bg-brand-800">
                                    {{ $pendingDecision === \App\Enums\QuotationStatus::Accepted ? 'Confirm acceptance' : 'Confirm rejection' }}
                                </button>
                            </form>
                        @endif
                        @if ($canDecide)
                            <form method="POST" action="{{ route('storefront.quote.track.offers.decision.send', ['offer' => $offer->id]) }}" class="mt-4 flex flex-wrap gap-3">
                                @csrf
                                <button name="decision" value="accepted" class="min-h-11 rounded-lg border border-slate-300 px-3 text-sm font-semibold text-slate-800 hover:bg-slate-50">Send code to accept</button>
                                <button name="decision" value="rejected" class="min-h-11 rounded-lg border border-slate-300 px-3 text-sm font-semibold text-slate-800 hover:bg-slate-50">Send code to reject</button>
                            </form>
                        @endif
                    </section>
                @endif

                <div class="mt-6">
                    @include('storefront.quote.messages', [
                        'quote' => $quotation,
                        'messages' => $messages,
                        'messageAction' => route('storefront.quote.track.messages.store', absolute: false),
                    ])
                </div>

                <form method="POST" action="{{ route('storefront.quote.track.revoke') }}" class="mt-6">
                    @csrf
                    <button type="submit" class="min-h-11 rounded-lg border border-slate-300 px-3 text-sm font-semibold text-slate-800 hover:bg-slate-50">Sign out of all links for this quotation</button>
                </form>
            @else
                <p class="mt-3 text-sm leading-relaxed text-slate-600">Open the tracking link in your quotation email, or ask for a new one below.</p>
                <noscript><p class="mt-2 text-sm text-slate-700">Enable JavaScript to open your private tracking link.</p></noscript>

                @if ($renewing)
                    <form method="POST" action="{{ route('storefront.quote.track.renew.verify') }}" class="mt-6 max-w-md space-y-4">
                        @csrf
                        <label for="tracking-verification-code" class="storefront-field-label">
                            Verification code
                            <input id="tracking-verification-code" name="verification_code" required type="text" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" class="storefront-input">
                        </label>
                        <button type="submit" class="inline-flex min-h-11 items-center rounded-xl bg-brand-700 px-4 text-sm font-semibold text-white hover:bg-brand-800">Email a new link</button>
                    </form>
                @endif

                <form method="POST" action="{{ route('storefront.quote.track.renew') }}" class="mt-6 max-w-md space-y-4">
                    @csrf
                    <label for="tracking-code" class="storefront-field-label">
                        Quotation number
                        <input id="tracking-code" name="code" required type="text" maxlength="20" class="storefront-input">
                    </label>
                    <label for="tracking-email" class="storefront-field-label">
                        Email address
                        <input id="tracking-email" name="email" required type="email" maxlength="255" autocomplete="email" class="storefront-input">
                    </label>
                    <button type="submit" class="inline-flex min-h-11 items-center rounded-xl bg-brand-700 px-4 text-sm font-semibold text-white hover:bg-brand-800">Send a verification code</button>
                </form>
            @endif
        </div>
    </main>
</body>
</html>

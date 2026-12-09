<x-layouts::app :title="$quote->code">
    <div class="mx-auto max-w-5xl space-y-5 px-4 py-8 sm:px-6 sm:py-12">
        <x-storefront.account-nav />
        @if (session('status'))
            <p role="status" class="rounded-lg bg-emerald-50 p-3 text-sm text-emerald-900">{{ session('status') }}</p>
        @endif
        @if ($errors->any())
            <p role="alert" class="rounded-lg bg-red-50 p-3 text-sm text-red-900">{{ $errors->first() }}</p>
        @endif
        <a href="{{ route('storefront.quotations.index') }}" wire:navigate class="inline-flex min-h-11 items-center text-sm font-semibold text-brand-800 hover:underline">Back to my quotations</a>
        <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
            <h1 class="text-3xl font-semibold tracking-tight text-slate-950">{{ $quote->code }}</h1>
            <span class="rounded-full bg-slate-100 px-3 py-1 text-sm text-slate-800">{{ $quote->status->getLabel() }}</span>
        </div>
        <section class="rounded-2xl border border-slate-200 bg-white p-5">
            <h2 class="text-lg font-semibold text-slate-950">Requested products</h2>
            <ul class="mt-2 divide-y divide-slate-200">
                @foreach ($items as $item)
                    <li class="flex flex-wrap justify-between gap-2 py-3">
                        <span>{{ $item->product_name }}</span>
                        <span class="text-sm text-slate-700">{{ number_format($item->quantity) }} {{ $item->unit }}</span>
                    </li>
                @endforeach
            </ul>
        </section>
        <section class="rounded-2xl border border-slate-200 bg-white p-5">
            <h2 class="text-lg font-semibold text-slate-950">Offers</h2>
            <ul class="mt-2 divide-y divide-slate-200">
                @forelse ($offers as $offer)
                    <li class="space-y-3 py-3">
                        <div class="flex flex-wrap justify-between gap-2">
                            <span>{{ $offer->number }} · {{ $offer->status->getLabel() }}</span>
                            <span>{{ \Illuminate\Support\Number::currency((float) $offer->grand_total, $offer->currency, 'en_IN') }}</span>
                        </div>
                        <p class="text-sm text-slate-700">Valid through {{ $offer->valid_until?->format('j F Y') }}</p>
                        @if ($offer->sent_at)
                            <a class="inline-flex min-h-11 items-center font-medium text-brand-800 underline" href="{{ route('quotation-offers.pdf', ['number' => $offer->number]) }}">Download PDF</a>
                        @endif
                        @if ($quote->status === \App\Enums\QuotationStatus::QuoteSent && $offer->status === \App\Enums\OfferStatus::Sent && $offer->valid_until?->isBefore(today()) === false)
                            <form method="POST" action="{{ route('storefront.quotations.decide', ['code' => $quote->code, 'number' => $offer->number]) }}" class="space-y-2">
                                @csrf
                                <input type="hidden" name="key" value="{{ \Illuminate\Support\Str::uuid() }}">
                                <label class="block text-sm font-medium" for="reason-{{ $offer->number }}">Notes for the marketplace <span class="font-normal">(optional)</span></label>
                                <textarea class="w-full rounded-lg border border-slate-300 p-2 text-sm" id="reason-{{ $offer->number }}" name="reason" maxlength="500" rows="2"></textarea>
                                <div class="flex flex-wrap gap-2">
                                    <button class="min-h-11 rounded-lg bg-brand-800 px-4 text-sm font-semibold text-white" name="decision" value="accepted">Accept offer</button>
                                    <button class="min-h-11 rounded-lg border border-slate-300 px-4 text-sm font-semibold" name="decision" value="negotiation">Request changes</button>
                                    <button class="min-h-11 rounded-lg border border-slate-300 px-4 text-sm font-semibold" name="decision" value="rejected">Decline offer</button>
                                </div>
                            </form>
                        @endif
                    </li>
                @empty
                    <li class="py-3 text-sm text-slate-700">Our team will share offers here when they are ready.</li>
                @endforelse
            </ul>
        </section>
        @include('storefront.quote.messages')
    </div>
</x-layouts::app>

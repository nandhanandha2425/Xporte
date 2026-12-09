<x-layouts::app title="My quotations">
    <div class="mx-auto max-w-5xl space-y-5 px-4 py-8 sm:px-6 sm:py-12">
        <x-storefront.account-nav />
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h1 class="text-3xl font-semibold tracking-tight text-slate-950">My quotations</h1>
            <a href="{{ route('storefront.quote') }}" data-quote-trigger class="inline-flex min-h-11 items-center rounded-xl bg-brand-700 px-4 text-sm font-semibold text-white hover:bg-brand-800">Request a quotation</a>
        </div>
        <ul class="divide-y divide-slate-200 overflow-hidden rounded-2xl border border-slate-200 bg-white">
            @forelse ($quotes as $quote)
                <li>
                    <a href="{{ route('storefront.quotations.show', $quote->code) }}" wire:navigate class="flex items-center justify-between gap-3 p-4 hover:bg-slate-50">
                        <span><strong class="block text-slate-950">{{ $quote->code }}</strong><span class="text-sm text-slate-600">{{ $quote->created_at?->format('j M Y') }}</span></span>
                        <span class="rounded-full bg-slate-100 px-3 py-1 text-sm text-slate-800">{{ $quote->status->getLabel() }}</span>
                    </a>
                </li>
            @empty
                <li class="px-4 py-8 text-sm text-slate-700">You have no quotation requests yet.</li>
            @endforelse
        </ul>
        {{ $quotes->links() }}
    </div>
</x-layouts::app>

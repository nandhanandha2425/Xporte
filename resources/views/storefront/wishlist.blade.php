@php
    /** @var list<\App\Domain\Catalog\PublicProductData> $products */
@endphp

<x-layouts::app title="Wishlist">
    <div class="mx-auto w-full max-w-7xl px-4 py-8 sm:px-6 sm:py-10 lg:px-8">
        <div class="flex flex-wrap items-end justify-between gap-x-6 gap-y-2">
            <div>
                <h1 class="text-2xl font-semibold tracking-tight text-slate-950 sm:text-3xl">Wishlist</h1>
                <p class="mt-1 text-sm text-slate-600">
                    @if ($products === [])
                        Products you save appear here.
                    @else
                        {{ count($products) }} saved {{ Str::plural('product', count($products)) }}. You can save up to {{ $limit }}.
                    @endif
                </p>
            </div>
        </div>
        <x-storefront.account-nav class="mt-5" />

        @if ($products === [])
            <div class="mt-6 grid min-h-72 place-items-center rounded-2xl border border-slate-200 bg-white px-5 py-12 text-center">
                <div class="max-w-sm">
                    <span class="mx-auto grid size-12 place-items-center rounded-full bg-brand-50 text-brand-700">
                        @svg('heroicon-o-heart', 'size-6', ['aria-hidden' => 'true'])
                    </span>
                    <h2 class="mt-4 text-lg font-bold tracking-tight text-slate-950">Your wishlist is empty</h2>
                    <p class="mt-2 text-sm leading-6 text-slate-600">Tap the heart on any product to keep it here while you compare suppliers.</p>
                    <a href="{{ route('storefront.products.index') }}" class="mt-5 inline-flex min-h-11 items-center rounded-xl bg-brand-700 px-5 text-sm font-semibold text-white hover:bg-brand-800" wire:navigate>Browse products</a>
                </div>
            </div>
        @else
            @if ($showPrices)
                <p class="mt-6 text-xs text-slate-600">Indicative prices per unit, excluding GST</p>
            @endif
            <ul class="mt-2 grid grid-cols-1 gap-3 min-[360px]:grid-cols-2 sm:gap-4 lg:grid-cols-4">
                @foreach ($products as $product)
                    <li><x-storefront.product-card :product="$product" :show-prices="$showPrices" /></li>
                @endforeach
            </ul>
            <div class="mt-8 flex flex-col gap-4 rounded-2xl border border-slate-200 bg-[#f5f7fa] p-5 sm:flex-row sm:items-center sm:justify-between sm:p-6">
                <div>
                    <h2 class="font-semibold text-slate-950">Ready to compare prices?</h2>
                    <p class="mt-1 text-sm leading-relaxed text-slate-600">Request a quotation and our team will check prices and terms with the suppliers.</p>
                </div>
                <a href="{{ route('storefront.quote') }}" data-quote-trigger class="inline-flex min-h-11 shrink-0 items-center justify-center rounded-xl bg-brand-700 px-5 text-sm font-semibold text-white transition hover:bg-brand-800 motion-reduce:transition-none">Request a quote</a>
            </div>
        @endif
    </div>
</x-layouts::app>

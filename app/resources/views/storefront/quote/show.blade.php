<x-layouts::app title="Request a quotation">
    <x-slot:meta>
        {{-- The form for a particular product is a variant of this page, so only the general form is indexed. --}}
        <x-storefront.seo
            title="Request a quotation"
            description="Share your sourcing requirements with our marketplace team and request a business quotation."
            :canonical="route('storefront.quote')"
            :indexable="request()->query() === []"
            :breadcrumbs="[['Home', route('home')], ['Request a quotation', null]]"
        />
    </x-slot:meta>

    <div class="mx-auto max-w-5xl px-4 py-7 sm:px-6 sm:py-12">
        <a href="{{ $product ? route('storefront.products.show', ['slug' => $product->slug]) : route('storefront.products.index') }}" class="inline-flex min-h-10 items-center gap-2 rounded text-sm font-medium text-brand-800" wire:navigate>
            @svg('heroicon-o-arrow-left', 'size-4', ['aria-hidden' => 'true'])
            {{ $product ? 'Back to product' : 'Browse products' }}
        </a>
        <h1 class="mt-3 text-3xl font-semibold tracking-tight text-slate-950 sm:text-4xl">Get a quotation</h1>
        <p class="mt-2 text-sm leading-relaxed text-slate-600 sm:text-base">One request, coordinated by the marketplace team.</p>

        <div class="mt-6 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            @include('storefront.quote.form')
        </div>
    </div>
</x-layouts::app>

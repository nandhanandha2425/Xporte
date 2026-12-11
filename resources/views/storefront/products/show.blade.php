@php
    /** @var \App\Domain\Catalog\PublicProductData $product */
    $isPreview = isset($previewBanner);
    $showPrices ??= true;
    $requestedOffering = request()->query('offering');
    $offering = collect($product->offerings)->first(fn ($option) => $option->type->value === $requestedOffering)
        ?? ($product->offerings[0] ?? null);

    $imageIndex = request()->integer('image', 1) - 1;
    $imageIndex = isset($product->images[$imageIndex]) ? $imageIndex : 0;
    $activeImage = $product->images[$imageIndex] ?? null;
    $detailUrl = fn (array $query): string => request()->url().'?'.\Illuminate\Support\Arr::query($query);

    $quoteUrl = $isPreview ? null : route('storefront.quote', array_filter([
        'product' => $product->slug,
        'offering' => $offering?->type->value,
    ]));
    $minimum = $offering === null ? $product->priceMin : $offering->priceMin;
    $maximum = $offering === null ? $product->priceMax : $offering->priceMax;
    $money = fn (string $amount): string => \App\Support\Storefront\Formats::price($amount);
    $price = $showPrices ? \App\Support\Storefront\Formats::priceRange($minimum, $maximum) : null;
    $supplier = $product->vendor;
    $siteName = app(\App\Settings\GeneralSettings::class)->site_name ?: config('app.name');
    $description = $product->shortDescription ?? ('Source '.$product->name.' on '.$siteName.'.');
    $breadcrumbs = [
        ['Home', route('home')],
        ['Products', route('storefront.products.index')],
        ...($product->category ? [[$product->category->name, $isPreview ? null : route('storefront.categories.show', ['slug' => $product->category->slug])]] : []),
        [$product->name, null],
    ];
@endphp

<x-layouts::app :title="$product->name">
    <x-slot:meta>
        @if ($isPreview)
            <meta name="robots" content="noindex,nofollow">
        @else
            <x-storefront.seo
                :title="$product->name"
                :description="$description"
                :canonical="route('storefront.products.show', ['slug' => $product->slug])"
                :image="$product->images !== [] ? url($product->images[0]['url']) : null"
                type="product"
                :indexable="request()->query() === []"
                :breadcrumbs="$breadcrumbs"
                :structured-data="[$structuredData]"
            />
        @endif
    </x-slot:meta>

    @if ($isPreview)
        <div class="sticky top-0 z-30 border-b border-amber-200 bg-amber-50">
            <p class="mx-auto max-w-7xl px-4 py-3 text-sm font-semibold text-amber-950 sm:px-6 lg:px-8">{{ $previewBanner }}</p>
        </div>
    @endif

    <div class="bg-gradient-to-b from-slate-50 via-white to-white">
    <article @class([
        'mx-auto max-w-7xl px-4 pt-5 sm:px-6 sm:pt-8 lg:px-8',
        'pb-32 md:pb-16' => $quoteUrl !== null,
        'pb-16' => $quoteUrl === null,
    ])>
        <x-storefront.breadcrumbs :items="$breadcrumbs" class="mb-5 sm:mb-7" />

        <div class="grid gap-6 lg:grid-cols-[minmax(0,1.05fr)_minmax(0,0.95fr)] lg:items-start lg:gap-10">
            @include('storefront.products.detail.gallery')

            <div class="min-w-0 space-y-6">
                <header>
                    <div class="mb-3 flex flex-wrap items-center gap-2">
                        @if ($product->category)
                            <p class="inline-flex items-center gap-2 text-xs font-bold tracking-[0.2em] text-brand-700 uppercase">
                                <span class="h-px w-6 bg-brand-500" aria-hidden="true"></span>
                                {{ $product->category->name }}
                            </p>
                        @endif
                        @if ($product->isVerifiedSupplier)
                            <p class="inline-flex items-center gap-1.5 rounded-full bg-brand-100 px-2.5 py-1 text-xs font-semibold text-brand-800">
                                @svg('heroicon-s-check-badge', 'size-4', ['aria-hidden' => 'true']) Verified supplier
                            </p>
                        @endif
                    </div>
                    <h1 class="text-3xl leading-[1.1] font-extrabold tracking-tight break-words text-slate-950 md:text-[2.75rem]">{{ $product->name }}</h1>
                    @if ($supplier !== null)
                        <p class="mt-3 text-sm text-slate-600">
                            by
                            @if ($isPreview)
                                <span class="font-semibold text-slate-900">{{ $supplier->name }}</span>
                            @else
                                <a href="{{ route('storefront.suppliers.show', ['slug' => $supplier->slug]) }}" class="font-semibold text-slate-900 underline decoration-brand-500 decoration-2 underline-offset-4 hover:text-brand-800" wire:navigate.hover>{{ $supplier->name }}</a>
                            @endif
                        </p>
                    @endif
                    @if ($product->shortDescription)
                        <p class="mt-4 max-w-xl text-base leading-relaxed text-slate-600">{{ $product->shortDescription }}</p>
                    @endif
                </header>

                <section id="ordering" aria-labelledby="ordering-title" class="scroll-mt-28 overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-xl shadow-slate-900/5">
                    <div class="relative isolate overflow-hidden bg-[#071524] px-5 py-5 text-white sm:px-7 sm:py-6">
                        <div aria-hidden="true" class="pbanner-orb pbanner-orb-a"></div>
                        <div aria-hidden="true" class="absolute inset-0 -z-10 bg-gradient-to-r from-[#071524] via-[#0b2036] to-[#071524]"></div>
                        <div class="flex flex-wrap items-center justify-between gap-4">
                            <div>
                                @if ($price !== null)
                                    <p class="text-xs font-semibold tracking-wide text-brand-200 uppercase">Indicative price · excl. GST</p>
                                    <p class="mt-1 text-3xl font-extrabold tracking-tight sm:text-4xl">
                                        {{ $price }} <span class="text-base font-medium text-slate-300">/ {{ $product->unit }}</span>
                                    </p>
                                @else
                                    <p class="text-xs font-semibold tracking-wide text-brand-200 uppercase">Pricing</p>
                                    <p class="mt-1 text-2xl font-bold">Price on request</p>
                                @endif
                            </div>
                            @if ($quoteUrl !== null)
                                <a href="{{ $quoteUrl }}" data-quote-trigger class="product-quote-button hidden min-h-12 items-center justify-center gap-2 rounded-full bg-gradient-to-br from-brand-500 to-brand-700 px-7 py-3 text-sm font-bold text-white shadow-lg shadow-black/30 hover:from-brand-600 hover:to-brand-800 md:inline-flex">
                                    Get Quote @svg('heroicon-o-arrow-up-right', 'size-4', ['aria-hidden' => 'true'])
                                </a>
                            @else
                                <button type="button" disabled class="min-h-12 cursor-not-allowed rounded-full bg-white/10 px-7 py-3 text-sm font-bold text-slate-300">Get Quote</button>
                            @endif
                        </div>
                    </div>

                    <div class="p-5 sm:p-7">
                        <h2 id="ordering-title" class="text-base font-bold text-slate-950">Sourcing options</h2>
                        @if ($product->offerings !== [])
                            <nav aria-label="Offering type" class="mt-3 flex flex-wrap gap-2">
                                @foreach ($product->offerings as $option)
                                    <a
                                        href="{{ $detailUrl(['offering' => $option->type->value, 'image' => $imageIndex + 1]) }}#ordering"
                                        data-product-offering
                                        @if ($offering?->type === $option->type) aria-current="true" @endif
                                        @class([
                                            'product-filter-chip inline-flex min-h-11 items-center rounded-full border px-4 py-2 text-sm font-semibold',
                                            'border-brand-600 bg-brand-50 text-brand-800 shadow-sm' => $offering?->type === $option->type,
                                            'border-slate-200 bg-white text-slate-700 hover:border-slate-400 hover:text-slate-950' => $offering?->type !== $option->type,
                                        ])
                                    >{{ $option->type->getLabel() }}</a>
                                @endforeach
                            </nav>
                        @endif

                        <dl class="mt-5 grid grid-cols-1 gap-3 text-sm min-[420px]:grid-cols-3">
                            <div class="rounded-2xl bg-slate-50 p-4">
                                <dt class="flex items-center gap-1.5 text-xs text-slate-600">@svg('heroicon-o-shopping-bag', 'size-4 text-brand-600', ['aria-hidden' => 'true']) Min. order</dt>
                                <dd class="mt-1.5 text-base font-bold text-slate-950">
                                    {{ ($offering?->moq ?? $product->minMoq) !== null ? \App\Support\Storefront\Formats::quantity($offering?->moq ?? $product->minMoq, $product->unit) : 'On request' }}
                                </dd>
                            </div>
                            <div class="rounded-2xl bg-slate-50 p-4">
                                <dt class="flex items-center gap-1.5 text-xs text-slate-600">@svg('heroicon-o-clock', 'size-4 text-brand-600', ['aria-hidden' => 'true']) Lead time</dt>
                                <dd class="mt-1.5 text-base font-bold text-slate-950">
                                    @if ($offering?->leadTimeMinDays !== null)
                                        {{ $offering->leadTimeMinDays }}@if ($offering->leadTimeMaxDays !== null && $offering->leadTimeMaxDays !== $offering->leadTimeMinDays)–{{ $offering->leadTimeMaxDays }}@endif days
                                    @elseif ($offering === null && $product->minLeadTimeDays !== null)
                                        {{ $product->minLeadTimeDays }}+ days
                                    @else
                                        On request
                                    @endif
                                </dd>
                            </div>
                            <div class="rounded-2xl bg-slate-50 p-4">
                                <dt class="flex items-center gap-1.5 text-xs text-slate-600">@svg('heroicon-o-cube', 'size-4 text-brand-600', ['aria-hidden' => 'true']) Availability</dt>
                                <dd class="mt-1.5 text-base font-bold text-slate-950">{{ $offering?->stockStatus?->getLabel() ?? 'Confirm with quote' }}</dd>
                            </div>
                        </dl>

                        @if ($offering !== null)
                            @include('storefront.products.detail.terms')
                        @endif
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 bg-slate-50 px-5 py-4 sm:px-7">
                        <div class="min-w-0 max-w-xs">
                            <p class="flex items-start gap-2 text-xs leading-relaxed text-slate-600">
                                @svg('heroicon-o-shield-check', 'mt-0.5 size-4 shrink-0 text-brand-600', ['aria-hidden' => 'true'])
                                XPORTE confirms pricing, samples and lead times with the supplier. No online payment.
                            </p>
                            @if ($price !== null)
                                <x-storefront.currency-note class="mt-1" />
                            @endif
                        </div>
                        @if ($quoteUrl !== null)
                            <x-storefront.wishlist-button :slug="$product->slug" :name="$product->name" labelled />
                        @endif
                    </div>
                </section>

                @if ($supplier !== null)
                    @include('storefront.products.detail.supplier')
                @endif
            </div>
        </div>

        @include('storefront.products.detail.specifications')
    </article>
    </div>

    @if ($quoteUrl !== null)
        <aside aria-label="Request a quotation" class="product-quote-dock fixed inset-x-0 bottom-[calc(var(--storefront-mobile-nav-height,4rem)+env(safe-area-inset-bottom))] z-30 border-t border-brand-200 px-4 py-2.5 md:hidden">
            <div class="mx-auto flex max-w-lg items-center justify-between gap-3">
                <div class="min-w-0">
                    <p class="truncate text-sm font-bold text-slate-950">{{ $price ?? 'Price on request' }}</p>
                    @if ($price !== null)
                        <p class="text-xs text-slate-600">per {{ $product->unit }} · indicative</p>
                    @endif
                </div>
                <a href="{{ $quoteUrl }}" data-quote-trigger class="product-quote-button inline-flex min-h-11 shrink-0 items-center justify-center gap-2 rounded-xl bg-brand-700 px-4 py-2 text-sm font-bold text-white hover:bg-brand-800">
                    Get Quote @svg('heroicon-o-arrow-up-right', 'size-4', ['aria-hidden' => 'true'])
                </a>
            </div>
        </aside>
    @endif
</x-layouts::app>

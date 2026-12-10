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
                    @if ($product->isVerifiedSupplier)
                        <p class="mb-3 inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-semibold text-emerald-800">
                            <span aria-hidden="true">✓</span> Verified supplier
                        </p>
                    @endif
                    <h1 class="text-3xl leading-[1.12] font-extrabold tracking-tight break-words text-slate-950 md:text-[2.75rem]">{{ $product->name }}</h1>
                    @if ($product->shortDescription)
                        <p class="mt-3 max-w-xl text-sm leading-relaxed text-slate-600 sm:text-base">{{ $product->shortDescription }}</p>
                    @endif
                </header>

                <section id="ordering" aria-labelledby="ordering-title" class="scroll-mt-6 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                    <div class="p-4 sm:p-6">
                        <h2 id="ordering-title" class="text-base font-bold text-slate-950">Sourcing options</h2>
                        @if ($product->offerings !== [])
                            <nav aria-label="Offering type" class="mt-3 flex flex-wrap gap-2">
                                @foreach ($product->offerings as $option)
                                    <a
                                        href="{{ $detailUrl(['offering' => $option->type->value, 'image' => $imageIndex + 1]) }}#ordering"
                                        data-product-offering
                                        @if ($offering?->type === $option->type) aria-current="true" @endif
                                        @class([
                                            'product-filter-chip inline-flex min-h-11 items-center rounded-lg border px-3 py-2 text-sm font-semibold',
                                            'border-brand-600 bg-brand-50 text-brand-800' => $offering?->type === $option->type,
                                            'border-slate-200 bg-white text-slate-700 hover:border-slate-400 hover:text-slate-950' => $offering?->type !== $option->type,
                                        ])
                                    >{{ $option->type->getLabel() }}</a>
                                @endforeach
                            </nav>
                        @endif

                        <dl class="mt-4 grid grid-cols-2 gap-x-4 gap-y-3 rounded-xl bg-slate-50 px-3 py-3 text-sm sm:grid-cols-3 sm:px-4">
                            <div>
                                <dt class="text-xs text-slate-600">Min. order</dt>
                                <dd class="mt-1 font-bold text-slate-950">
                                    {{ ($offering?->moq ?? $product->minMoq) !== null ? \App\Support\Storefront\Formats::quantity($offering?->moq ?? $product->minMoq, $product->unit) : 'On request' }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-xs text-slate-600">Lead time</dt>
                                <dd class="mt-1 font-bold text-slate-950">
                                    @if ($offering?->leadTimeMinDays !== null)
                                        {{ $offering->leadTimeMinDays }}@if ($offering->leadTimeMaxDays !== null && $offering->leadTimeMaxDays !== $offering->leadTimeMinDays)–{{ $offering->leadTimeMaxDays }}@endif days
                                    @elseif ($offering === null && $product->minLeadTimeDays !== null)
                                        {{ $product->minLeadTimeDays }}+ days
                                    @else
                                        On request
                                    @endif
                                </dd>
                            </div>
                            <div>
                                <dt class="text-xs text-slate-600">Availability</dt>
                                <dd class="mt-1 font-bold text-slate-950">{{ $offering?->stockStatus?->getLabel() ?? 'Confirm with quote' }}</dd>
                            </div>
                        </dl>

                        @if ($offering !== null)
                            @include('storefront.products.detail.terms')
                        @endif
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 px-4 py-4 sm:px-6">
                        <div>
                            @if ($price !== null)
                                <p class="text-xs font-medium text-slate-600">Indicative price · excl. GST</p>
                                <p class="mt-1 text-xl font-extrabold tracking-tight text-slate-950 sm:text-2xl">
                                    {{ $price }} <span class="text-sm font-medium text-slate-600">/ {{ $product->unit }}</span>
                                </p>
                                <x-storefront.currency-note class="mt-1 max-w-xs" />
                            @else
                                <p class="text-lg font-bold text-slate-950">Price on request</p>
                            @endif
                        </div>

                        @if ($quoteUrl !== null)
                            <div class="flex items-center gap-2">
                                <x-storefront.wishlist-button :slug="$product->slug" :name="$product->name" labelled />
                                <a href="{{ $quoteUrl }}" data-quote-trigger class="product-quote-button hidden min-h-12 items-center justify-center gap-2 rounded-xl bg-brand-700 px-5 py-3 text-sm font-bold text-white hover:bg-brand-800 md:inline-flex">
                                    Get Quote @svg('heroicon-o-arrow-up-right', 'size-4', ['aria-hidden' => 'true'])
                                </a>
                            </div>
                        @else
                            <button type="button" disabled class="min-h-12 cursor-not-allowed rounded-xl bg-slate-100 px-5 py-3 text-sm font-bold text-slate-600">Get Quote</button>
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

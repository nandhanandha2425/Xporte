<x-layouts::app>
    @php
        $siteName = app(\App\Settings\GeneralSettings::class)->site_name ?: config('app.name');
        $structuredData = [
            [
                '@context' => 'https://schema.org',
                '@type' => 'WebSite',
                'name' => $siteName,
                'url' => route('home'),
                'potentialAction' => [
                    '@type' => 'SearchAction',
                    'target' => ['@type' => 'EntryPoint', 'urlTemplate' => route('storefront.products.index').'?q={search_term_string}'],
                    'query-input' => 'required name=search_term_string',
                ],
            ],
            [
                '@context' => 'https://schema.org',
                '@type' => 'Organization',
                'name' => $siteName,
                'url' => route('home'),
            ],
        ];
    @endphp
    <x-slot:meta>
        <x-storefront.seo
            :title="$siteName.' · B2B sourcing made simple'"
            description="Source wholesale, white label and pre-order products from suppliers. Get one marketplace team to manage your business quotation."
            :canonical="route('home')"
            :structured-data="$structuredData"
        />
    </x-slot:meta>

    @php
        $offeringOptions = [
            [
                'type' => \App\Enums\OfferingType::ReadyToShip,
                'icon' => 'heroicon-o-cube',
                'description' => 'In-stock products for quicker dispatch.',
            ],
            [
                'type' => \App\Enums\OfferingType::WhiteLabeling,
                'icon' => 'heroicon-o-tag',
                'description' => 'Products made or packaged for your brand.',
            ],
            [
                'type' => \App\Enums\OfferingType::PreOrder,
                'icon' => 'heroicon-o-calendar-days',
                'description' => 'Reserve quantities ahead of production.',
            ],
        ];

        $trustPoints = [
            [
                'icon' => 'heroicon-o-shield-check',
                'title' => 'Supplier screening',
                'description' => 'Look for the verified badge when comparing suppliers.',
            ],
            [
                'icon' => 'heroicon-o-chat-bubble-left-right',
                'title' => 'Marketplace-managed quotes',
                'description' => 'One team coordinates your requirements and supplier responses.',
            ],
            [
                'icon' => 'heroicon-o-clipboard-document-check',
                'title' => 'Clear sourcing terms',
                'description' => 'Check minimum quantities and lead times before requesting a quote.',
            ],
        ];

        $featuredOnly = $products->isNotEmpty() && $products->every(fn ($product) => $product->isFeatured);
    @endphp

    <section aria-labelledby="home-heading" class="border-b border-slate-200/80 bg-[#f5f7fa]">
        <div class="mx-auto grid max-w-7xl items-center gap-8 px-4 py-9 sm:px-6 sm:py-12 lg:grid-cols-[0.95fr_1.05fr] lg:gap-14 lg:px-8 lg:py-16">
            <div class="max-w-xl">
                <p class="mb-3.5 text-xs font-bold uppercase tracking-[0.14em] text-brand-700 sm:mb-4">B2B sourcing marketplace</p>
                <h1 id="home-heading" class="text-[2.65rem] leading-[1.05] font-semibold tracking-[-0.055em] text-slate-950 sm:text-5xl lg:text-[3.75rem]">
                    @if ($banner)
                        {{ $banner['title'] }}
                    @else
                        Source in bulk.<br class="hidden sm:block"> Build with confidence.
                    @endif
                </h1>
                <p class="mt-4 max-w-lg text-base leading-relaxed text-slate-600 sm:mt-5 sm:text-lg">
                    {{ $banner['subtitle'] ?? 'Find stock, plan a production run, or develop a product for your brand. Our marketplace team handles the quotation.' }}
                </p>
                <div class="mt-6 flex flex-wrap items-center gap-2.5 sm:mt-8 sm:gap-3">
                    <a href="{{ $banner['href'] ?? route('storefront.products.index') }}" class="inline-flex min-h-11 items-center justify-center gap-2 rounded-xl bg-brand-700 px-4 py-3 text-sm font-semibold text-white transition hover:bg-brand-800 motion-reduce:transition-none sm:px-5">
                        {{ $banner && $banner['href'] && $banner['label'] ? $banner['label'] : 'Browse products' }}
                        @svg('heroicon-o-arrow-right', 'size-4 shrink-0', ['aria-hidden' => 'true'])
                    </a>
                    <a href="{{ route('storefront.quote') }}" data-quote-trigger class="inline-flex min-h-11 items-center justify-center rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm font-semibold text-slate-900 transition hover:border-slate-500 motion-reduce:transition-none sm:px-5">
                        Request a quote
                    </a>
                </div>
            </div>

            <picture class="block overflow-hidden rounded-2xl bg-slate-200 shadow-sm">
                @if ($banner && $banner['mobileImage'])
                    <source media="(max-width: 639px)" srcset="{{ $banner['mobileImage'] }}">
                @endif
                <img
                    src="{{ $banner['image'] ?? asset('images/storefront/sourcing-warehouse.webp') }}"
                    @unless ($banner)
                        srcset="{{ asset('images/storefront/sourcing-warehouse-800.webp') }} 800w, {{ asset('images/storefront/sourcing-warehouse.webp') }} 1200w"
                        sizes="(min-width: 1280px) 640px, (min-width: 1024px) 52vw, 100vw"
                    @endunless
                    alt="{{ $banner ? '' : 'Pallets and packed goods inside a wholesale distribution warehouse' }}"
                    width="1200"
                    height="800"
                    fetchpriority="high"
                    decoding="async"
                    class="aspect-[16/10] w-full object-cover sm:aspect-[16/9] lg:aspect-[3/2]"
                >
            </picture>
        </div>
    </section>

    <section aria-labelledby="offerings-heading" class="mx-auto max-w-7xl px-4 pt-9 sm:px-6 sm:pt-12 lg:px-8">
        <h2 id="offerings-heading" class="text-2xl font-semibold tracking-tight text-slate-950 sm:text-3xl">Shop by sourcing type</h2>
        <ul class="mt-4 grid gap-2.5 sm:mt-5 sm:grid-cols-3 sm:gap-4">
            @foreach ($offeringOptions as $option)
                <li>
                    <a href="{{ route('storefront.offerings.show', ['offering' => $option['type']->slug()]) }}" wire:navigate.hover
                        class="group flex h-full items-center gap-3 rounded-2xl border border-slate-200 bg-white p-3 shadow-sm transition hover:border-brand-200 hover:shadow-md motion-reduce:transition-none sm:gap-3.5 sm:p-4">
                        <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-brand-50 text-brand-700 sm:size-12">
                            @svg($option['icon'], 'size-5 sm:size-6', ['aria-hidden' => 'true'])
                        </span>
                        <span class="min-w-0 flex-1">
                            <span class="block font-semibold leading-snug text-slate-900">{{ $option['type']->getLabel() }}</span>
                            <span class="mt-1 block text-sm leading-snug text-slate-600">{{ $option['description'] }}</span>
                        </span>
                        @svg('heroicon-o-arrow-right', 'size-4 shrink-0 text-slate-500 group-hover:text-brand-700', ['aria-hidden' => 'true'])
                    </a>
                </li>
            @endforeach
        </ul>
    </section>

    @if ($products->isNotEmpty())
        <section aria-labelledby="products-heading" class="mx-auto max-w-7xl px-4 pt-9 sm:px-6 sm:pt-12 lg:px-8">
            <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
                <h2 id="products-heading" class="text-2xl font-semibold tracking-tight text-slate-950 sm:text-3xl">{{ $featuredOnly ? 'Featured products' : 'Products to explore' }}</h2>
                <a href="{{ route('storefront.products.index') }}" wire:navigate.hover class="inline-flex min-h-11 items-center gap-2 rounded-md text-sm font-semibold text-brand-700 hover:text-brand-800 hover:underline">
                    View all products
                    @svg('heroicon-o-arrow-right', 'size-4', ['aria-hidden' => 'true'])
                </a>
            </div>
            <ul class="mt-3 grid grid-cols-2 gap-2.5 sm:mt-4 sm:gap-4 lg:grid-cols-4">
                @foreach ($products as $product)
                    <li>
                        <x-storefront.product-card :product="$product" />
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    <section id="categories" aria-labelledby="categories-heading" class="mx-auto max-w-7xl scroll-mt-6 px-4 py-9 sm:px-6 sm:py-12 lg:px-8">
        <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
            <h2 id="categories-heading" class="text-2xl font-semibold tracking-tight text-slate-950 sm:text-3xl">Browse categories</h2>
            @if ($categories->isNotEmpty())
                <a href="{{ route('storefront.categories.index') }}" wire:navigate.hover class="inline-flex min-h-11 items-center gap-2 rounded-md text-sm font-semibold text-brand-700 hover:text-brand-800 hover:underline">
                    All categories
                    @svg('heroicon-o-arrow-right', 'size-4', ['aria-hidden' => 'true'])
                </a>
            @endif
        </div>
        @if ($categories->isEmpty())
            <p class="mt-3 text-sm text-slate-600">Categories will appear here as the catalog grows.</p>
        @else
            <ul class="mt-4 grid gap-2.5 sm:mt-5 sm:grid-cols-2 sm:gap-4 lg:grid-cols-4">
                @foreach ($categories as $category)
                    <li>
                        <a href="{{ route('storefront.categories.show', ['slug' => $category->slug]) }}" wire:navigate.hover
                            class="group flex h-full items-center gap-3 rounded-2xl border border-slate-200 bg-white p-4 transition hover:border-brand-200 hover:shadow-sm motion-reduce:transition-none">
                            <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-slate-100 text-slate-600">
                                @svg('heroicon-o-squares-2x2', 'size-5', ['aria-hidden' => 'true'])
                            </span>
                            <span class="min-w-0 flex-1">
                                <span class="block font-semibold leading-snug text-slate-900">{{ $category->name }}</span>
                                @if ($category->children !== [])
                                    <span class="mt-1 block text-xs leading-normal text-slate-600">{{ collect($category->children)->take(3)->pluck('name')->join(', ') }}</span>
                                @endif
                            </span>
                            @svg('heroicon-o-arrow-right', 'size-4 shrink-0 text-slate-500 group-hover:text-brand-700', ['aria-hidden' => 'true'])
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    <section aria-label="How sourcing works" class="border-y border-slate-200/80 bg-[#f5f7fa]">
        <ul class="mx-auto grid max-w-7xl gap-5 px-4 py-7 sm:grid-cols-3 sm:px-6 sm:py-9 lg:gap-8 lg:px-8">
            @foreach ($trustPoints as $point)
                <li class="flex items-start gap-3">
                    @svg($point['icon'], 'mt-0.5 size-5 shrink-0 text-brand-700', ['aria-hidden' => 'true'])
                    <div>
                        <p class="text-sm font-semibold text-slate-900">{{ $point['title'] }}</p>
                        <p class="mt-1 text-sm leading-relaxed text-slate-600">{{ $point['description'] }}</p>
                    </div>
                </li>
            @endforeach
        </ul>
    </section>

    <section aria-labelledby="supplier-band-heading" class="mx-auto max-w-7xl px-4 py-9 sm:px-6 sm:py-12 lg:px-8">
        <div class="flex flex-col gap-5 rounded-2xl bg-slate-900 p-6 text-white sm:flex-row sm:items-center sm:justify-between sm:p-8">
            <div class="max-w-2xl">
                <p class="text-xs font-bold tracking-[0.14em] text-brand-200 uppercase">For suppliers</p>
                <h2 id="supplier-band-heading" class="mt-2 text-2xl font-semibold tracking-tight sm:text-3xl">Sell to business buyers</h2>
                <p class="mt-2 text-sm leading-relaxed text-slate-300 sm:text-base">List Ready to Ship, Pre-Order and White Labeling products. Our team brings you quotation requests and handles every buyer conversation.</p>
            </div>
            <a href="{{ route('storefront.become-supplier') }}" wire:navigate.hover class="inline-flex min-h-11 shrink-0 items-center justify-center gap-2 rounded-xl bg-white px-5 text-sm font-semibold text-slate-950 transition hover:bg-slate-100 motion-reduce:transition-none">
                Become a supplier
                @svg('heroicon-o-arrow-right', 'size-4 shrink-0', ['aria-hidden' => 'true'])
            </a>
        </div>
    </section>
</x-layouts::app>

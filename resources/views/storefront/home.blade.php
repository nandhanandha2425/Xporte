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

        $process = [
            ['heroicon-o-building-storefront', 'Explore a showroom', 'Meet verified suppliers, watch their tours, and compare the products they make.'],
            ['heroicon-o-document-text', 'Send your brief', 'Tell us the quantities, specifications and timing you need.'],
            ['heroicon-o-chat-bubble-left-right', 'Review your quote', 'We coordinate supplier responses so you can compare pricing, samples, and lead times.'],
            ['heroicon-o-clipboard-document-check', 'Confirm your requirements', 'Use your quotation to agree on the details for your order or production run.'],
        ];
    @endphp

    <x-slot:meta>
        <x-storefront.seo
            :title="$siteName.' · Virtual supplier showrooms'"
            description="Explore verified supplier showrooms, discover ready to ship, pre-order and private label collections, and send a bulk inquiry."
            :canonical="route('home')"
            :structured-data="$structuredData"
        />
    </x-slot:meta>

    @include('storefront.partials.home-hero')

    @include('storefront.partials.home-categories')
    @include('storefront.partials.home-showrooms')
    @include('storefront.partials.home-collections')

    @if ($products->isNotEmpty())
        @php($featuredOnly = $products->every(fn ($product) => $product->isFeatured))
        {{--
            Featured products: links switch the sort (they work without JavaScript). ux-products.js slides the tab
            underline, swaps the cards in place, and drives the row's arrows, edge fades and progress line.
        --}}
        <section id="home-products" data-featured aria-labelledby="products-heading" class="featured-products mx-auto max-w-7xl scroll-mt-16 px-4 pt-14 pb-14 sm:px-6 sm:pt-20 sm:pb-20 lg:px-8">
            <div data-reveal class="flex flex-wrap items-end justify-between gap-x-6 gap-y-4">
                <div class="storefront-reveal min-w-0">
                    <p class="flex items-center gap-2.5 text-xs font-bold tracking-[0.18em] text-brand-700 uppercase">
                        <span aria-hidden="true" class="h-px w-7 bg-brand-600"></span>
                        Curated for bulk buyers
                    </p>
                    <h2 id="products-heading" data-featured-heading class="mt-2.5 text-3xl font-bold tracking-[-0.04em] text-slate-950 sm:text-5xl">{{ $featuredOnly ? 'Featured products' : 'Products to explore' }}</h2>
                    <p class="mt-3 max-w-xl text-sm leading-relaxed text-slate-600 sm:text-base">Sourcing options, indicative pricing and minimum orders at a glance.</p>
                </div>
                <a href="{{ route('storefront.products.index') }}" wire:navigate.hover class="featured-all storefront-reveal group/all inline-flex min-h-11 items-center gap-2 rounded-full border border-slate-300 bg-white px-5 text-sm font-semibold text-slate-900 shadow-sm transition-colors hover:border-slate-950 hover:bg-slate-950 hover:text-white motion-reduce:transition-none">
                    View all products
                    @svg('heroicon-o-arrow-right', 'featured-all-icon size-4', ['aria-hidden' => 'true'])
                </a>
            </div>

            <div class="mt-8 flex items-end justify-between gap-4 border-b border-slate-200 sm:mt-10">
                <nav aria-label="Sort products on the homepage" data-featured-tabs class="featured-tabs relative -mb-px min-w-0 overflow-x-auto [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
                    <ul class="flex w-max gap-1 sm:gap-2">
                        @foreach ($productSortOptions as $sort => $label)
                            <li>
                                <a href="{{ route('home', $sort === 'recommended' ? [] : ['products' => $sort]) }}#home-products" data-featured-tab
                                    @if ($productSort === $sort) aria-current="true" @endif
                                    class="featured-tab relative inline-flex min-h-12 items-center rounded-md px-3 text-sm font-semibold whitespace-nowrap text-slate-600 transition-colors hover:text-slate-950 aria-[current=true]:text-slate-950 focus-visible:-outline-offset-2 motion-reduce:transition-none sm:px-4 sm:text-[0.95rem]">
                                    {{ $label }}
                                </a>
                            </li>
                        @endforeach
                    </ul>
                    <span aria-hidden="true" data-featured-indicator class="featured-indicator pointer-events-none absolute bottom-0 left-0 h-0.5 w-px rounded-full bg-brand-600"></span>
                </nav>
                <div data-featured-controls class="featured-controls mb-1 hidden shrink-0 gap-2 sm:flex">
                    <button type="button" data-featured-prev aria-controls="home-products-row" aria-label="Previous products" class="featured-arrow grid size-11 cursor-pointer place-items-center rounded-full border border-slate-300 bg-white text-slate-900 transition-colors hover:border-slate-950 hover:bg-slate-950 hover:text-white disabled:cursor-default disabled:border-slate-200 disabled:bg-white disabled:text-slate-300 motion-reduce:transition-none">
                        @svg('heroicon-m-chevron-left', 'size-5', ['aria-hidden' => 'true'])
                    </button>
                    <button type="button" data-featured-next aria-controls="home-products-row" aria-label="Next products" class="featured-arrow grid size-11 cursor-pointer place-items-center rounded-full border border-slate-300 bg-white text-slate-900 transition-colors hover:border-slate-950 hover:bg-slate-950 hover:text-white disabled:cursor-default disabled:border-slate-200 disabled:bg-white disabled:text-slate-300 motion-reduce:transition-none">
                        @svg('heroicon-m-chevron-right', 'size-5', ['aria-hidden' => 'true'])
                    </button>
                </div>
            </div>
            <p data-featured-status aria-live="polite" class="sr-only"></p>

            <div data-featured-viewport class="featured-viewport -mx-4 mt-6 sm:-mx-6 lg:mx-0">
                <ul id="home-products-row" data-featured-track data-reveal aria-labelledby="products-heading" class="featured-track flex snap-x snap-mandatory scroll-px-4 gap-3 overflow-x-auto overscroll-x-contain px-4 pt-2 pb-10 [scrollbar-width:none] sm:scroll-px-6 sm:gap-5 sm:px-6 lg:-mx-4 lg:scroll-px-4 lg:px-4 [&::-webkit-scrollbar]:hidden">
                    @foreach ($products as $product)
                        <li class="featured-item storefront-reveal w-[68%] max-w-80 min-w-0 shrink-0 snap-start min-[480px]:w-[46%] sm:w-[40%] md:w-[31%] lg:w-[calc((100%-3.75rem)/4)] lg:max-w-none"><x-storefront.product-card :product="$product" /></li>
                    @endforeach
                </ul>
                <div aria-hidden="true" data-featured-progress class="featured-progress mx-4 -mt-5 h-0.5 overflow-hidden rounded-full bg-slate-200 sm:mx-6 lg:mx-0">
                    <span data-featured-progress-bar class="featured-progress-bar block h-full w-full origin-left rounded-full bg-slate-900"></span>
                </div>
            </div>
        </section>
    @endif


    <section id="how-it-works" aria-labelledby="sourcing-steps-heading" class="scroll-mt-6 border-y border-slate-200 bg-white">
        <div class="mx-auto max-w-7xl px-4 py-12 sm:px-6 sm:py-16 lg:px-8">
            <h2 id="sourcing-steps-heading" class="text-3xl font-bold tracking-[-0.04em] text-slate-950 sm:text-4xl">How XPORTE works</h2>
            <ol class="mt-6 grid gap-3 sm:mt-8 sm:grid-cols-2 sm:gap-4 lg:grid-cols-4">
                @foreach ($process as [$icon, $title, $description])
                    <li class="rounded-xl border border-slate-200 bg-slate-50 p-5 sm:p-6">
                        <span class="inline-grid size-11 place-items-center rounded-full bg-brand-100 text-brand-800">
                            @svg($icon, 'size-5', ['aria-hidden' => 'true'])
                        </span>
                        <h3 class="mt-4 font-bold text-slate-950">{{ $title }}</h3>
                        <p class="mt-2 text-sm leading-relaxed text-slate-600">{{ $description }}</p>
                    </li>
                @endforeach
            </ol>
        </div>
    </section>

    @include('storefront.partials.showroom-inquiry')

    <section aria-labelledby="supplier-band-heading" class="bg-[#0b2542] text-white">
        <div class="mx-auto flex max-w-7xl flex-col gap-6 px-4 py-9 sm:px-6 sm:py-11 lg:flex-row lg:items-center lg:justify-between lg:px-8">
            <div class="max-w-xl">
                <h2 id="supplier-band-heading" class="text-2xl font-bold tracking-tight sm:text-3xl">Bring your showroom to business buyers</h2>
                <p class="mt-2 text-sm leading-relaxed text-slate-200 sm:text-base">Show your products and capabilities. XPORTE screens suppliers and coordinates buyer inquiries.</p>
            </div>
            <a href="{{ route('storefront.become-supplier') }}" wire:navigate.hover class="inline-flex min-h-12 w-fit shrink-0 items-center justify-center gap-2.5 rounded-lg bg-white px-5 text-sm font-semibold text-slate-950 hover:bg-slate-100">
                Become a supplier
                @svg('heroicon-o-arrow-right', 'size-4 shrink-0', ['aria-hidden' => 'true'])
            </a>
        </div>
    </section>
</x-layouts::app>

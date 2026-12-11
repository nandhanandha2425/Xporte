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


    {{--
        "How XPORTE works": four steps joined by a line that draws itself and a light that travels along it. Icons pulse
        in turn. Plain markup without JavaScript (the line is simply drawn); reveal and motion respect reduced motion.
    --}}
    <section id="how-it-works" aria-labelledby="sourcing-steps-heading" class="relative isolate scroll-mt-6 overflow-hidden border-y border-slate-200 bg-white">
        <div aria-hidden="true" class="pointer-events-none absolute inset-0 -z-10">
            <div class="flow-orb absolute -top-32 -right-24 size-96 rounded-full bg-brand-100/70 blur-3xl"></div>
            <div class="absolute inset-0 bg-[radial-gradient(circle_at_1px_1px,rgb(15_23_42/0.06)_1px,transparent_0)] bg-[size:26px_26px] mask-[radial-gradient(ellipse_at_top_left,black,transparent_70%)]"></div>
        </div>
        <div class="mx-auto max-w-7xl px-4 py-14 sm:px-6 sm:py-20 lg:px-8">
            <div data-reveal class="flex flex-wrap items-end justify-between gap-x-6 gap-y-4">
                <div class="storefront-reveal">
                    <p class="text-xs font-bold tracking-[0.18em] text-brand-700 uppercase">Simple, guided sourcing</p>
                    <h2 id="sourcing-steps-heading" class="mt-2 text-3xl font-bold tracking-[-0.04em] text-slate-950 sm:text-5xl">How XPORTE works</h2>
                    <p class="mt-3 max-w-xl text-sm leading-relaxed text-slate-600 sm:text-base">From your first showroom visit to a confirmed production run, in four clear steps.</p>
                </div>
                <a href="#inquiry" class="storefront-reveal group/brief inline-flex min-h-11 items-center gap-2 rounded-full bg-slate-950 px-5 text-sm font-semibold text-white shadow-lg shadow-slate-950/15 transition hover:bg-brand-700 motion-reduce:transition-none">
                    Send your brief
                    @svg('heroicon-o-arrow-down', 'size-4 transition-transform group-hover/brief:translate-y-0.5', ['aria-hidden' => 'true'])
                </a>
            </div>

            <div data-reveal class="relative mt-10 sm:mt-12">
                {{-- The connector: runs from the first step's icon to the last, behind the cards, so it shows in the gaps. --}}
                <div aria-hidden="true" class="absolute top-[3.25rem] left-[3.25rem] hidden h-0.5 w-[calc(75%+0.9375rem)] -translate-y-1/2 rounded-full bg-slate-200 lg:block">
                    <div class="flow-line h-full origin-left rounded-full bg-linear-to-r from-brand-600 via-brand-500 to-brand-200"></div>
                    <span class="flow-dot absolute top-1/2 left-0 size-3 -translate-x-1/2 -translate-y-1/2 rounded-full bg-brand-500 shadow-[0_0_0_4px_rgb(249_115_22/0.2),0_0_18px_4px_rgb(249_115_22/0.5)]"></span>
                </div>

                <ol class="relative grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
                    @foreach ($process as $index => [$icon, $title, $description])
                        <li class="storefront-reveal flow-step group/step relative">
                            <div class="relative h-full overflow-hidden rounded-2xl border border-slate-200 bg-white p-6 shadow-sm transition duration-300 group-hover/step:-translate-y-1.5 group-hover/step:border-brand-200 group-hover/step:shadow-xl group-hover/step:shadow-brand-900/10 motion-reduce:transition-none motion-reduce:group-hover/step:translate-y-0">
                                <span aria-hidden="true" class="pointer-events-none absolute -top-3 right-3 text-8xl font-black tracking-tighter text-slate-100 transition duration-300 select-none group-hover/step:text-brand-100">{{ $index + 1 }}</span>
                                <span class="relative grid size-14 place-items-center rounded-2xl bg-linear-to-br from-brand-500 to-brand-700 text-white shadow-lg shadow-brand-600/30 transition duration-300 group-hover/step:rotate-[-6deg] group-hover/step:scale-110 motion-reduce:transition-none motion-reduce:group-hover/step:transform-none">
                                    <span aria-hidden="true" class="flow-ring absolute inset-0 rounded-2xl border-2 border-brand-500"></span>
                                    @svg($icon, 'size-6', ['aria-hidden' => 'true'])
                                </span>
                                <p class="relative mt-5 text-xs font-bold tracking-[0.16em] text-brand-700 uppercase">Step {{ $index + 1 }}</p>
                                <h3 class="relative mt-1 text-lg font-bold text-slate-950">{{ $title }}</h3>
                                <p class="relative mt-2 text-sm leading-relaxed text-slate-600">{{ $description }}</p>
                            </div>
                        </li>
                    @endforeach
                </ol>
            </div>
        </div>
    </section>

    @include('storefront.partials.showroom-inquiry')

    <section data-reveal aria-labelledby="supplier-band-heading" class="sup-band relative isolate overflow-hidden bg-gradient-to-br from-white via-white to-[#fff1e4] text-slate-950">
        <div aria-hidden="true" class="sup-orb sup-orb-a"></div>
        <div aria-hidden="true" class="sup-orb sup-orb-b"></div>
        <div aria-hidden="true" class="sup-orb sup-orb-c"></div>
        <div aria-hidden="true" class="absolute inset-0 -z-10 bg-[radial-gradient(circle_at_1px_1px,rgb(254_88_2/0.08)_1px,transparent_0)] [background-size:26px_26px] [mask-image:radial-gradient(ellipse_at_70%_40%,black,transparent_70%)]"></div>
        <div aria-hidden="true" class="absolute inset-x-0 top-0 h-px bg-gradient-to-r from-transparent via-brand-500/60 to-transparent"></div>
        <div class="mx-auto grid max-w-7xl items-center gap-12 px-4 py-14 sm:px-6 sm:py-20 lg:grid-cols-[1.05fr_1fr] lg:gap-16 lg:px-8">
            <div>
                <p class="storefront-reveal inline-flex items-center gap-2 text-xs font-semibold uppercase tracking-[0.2em] text-brand-700">
                    <span class="sup-rule h-px w-8 bg-brand-600" aria-hidden="true"></span>
                    For suppliers
                </p>
                <h2 id="supplier-band-heading" class="storefront-reveal mt-4 text-3xl leading-tight font-bold tracking-tight text-[#0b2542] sm:text-4xl lg:text-5xl">Bring your showroom to <span class="sup-gradient-text">business buyers</span></h2>
                <p class="storefront-reveal mt-4 max-w-xl text-base leading-relaxed text-slate-600 sm:text-lg">Show your products and capabilities to international fashion buyers. XPORTE screens every supplier and coordinates the inquiries, so you spend your time making.</p>
                <ul class="mt-6 grid gap-2.5 text-sm font-medium text-slate-700 sm:grid-cols-2">
                    @foreach (['Verified supplier badge', 'Your own virtual showroom', 'Qualified buyer inquiries', 'One team handles quotations'] as $point)
                        <li class="storefront-reveal sup-point flex items-center gap-2.5">
                            @svg('heroicon-s-check-circle', 'sup-tick size-5 shrink-0 text-brand-600', ['aria-hidden' => 'true'])
                            {{ $point }}
                        </li>
                    @endforeach
                </ul>
                <div class="storefront-reveal mt-8 flex flex-wrap items-center gap-x-6 gap-y-3">
                    <a href="{{ route('storefront.become-supplier') }}" wire:navigate.hover class="sup-btn inline-flex min-h-12 items-center justify-center gap-2.5 rounded-xl bg-[#0b2542] px-6 text-sm font-semibold text-white shadow-lg shadow-[#0b2542]/25 transition hover:-translate-y-0.5 hover:bg-[#071a2e] hover:shadow-xl hover:shadow-[#0b2542]/30 motion-reduce:transition-none motion-reduce:hover:translate-y-0">
                        Become a supplier
                        @svg('heroicon-o-arrow-right', 'sup-btn-arrow size-4 shrink-0', ['aria-hidden' => 'true'])
                    </a>
                    <a href="{{ url('/vendor/login') }}" class="text-sm font-semibold text-[#0b2542] underline decoration-brand-500 decoration-2 underline-offset-4 transition-colors hover:text-brand-700">Supplier sign in</a>
                </div>
            </div>

            <div class="storefront-reveal relative mx-auto grid w-full max-w-lg grid-cols-5 grid-rows-2 gap-3 sm:gap-4" aria-hidden="true">
                <div class="sup-float sup-tile col-span-3 row-span-2 overflow-hidden rounded-3xl shadow-[0_30px_60px_-28px_rgb(15_23_42/0.35)] ring-1 ring-white/70">
                    <img src="{{ asset('images/storefront/categories/leather-garments.webp') }}" alt="" width="640" height="800" loading="lazy" decoding="async" class="aspect-[4/5] size-full object-cover">
                </div>
                <div class="sup-float sup-float-b sup-tile col-span-2 overflow-hidden rounded-3xl shadow-[0_22px_44px_-24px_rgb(15_23_42/0.3)] ring-1 ring-white/70">
                    <img src="{{ asset('images/storefront/categories/knitwear.webp') }}" alt="" width="400" height="400" loading="lazy" decoding="async" class="aspect-square size-full object-cover">
                </div>
                <div class="sup-float sup-float-c sup-tile col-span-2 overflow-hidden rounded-3xl shadow-[0_22px_44px_-24px_rgb(15_23_42/0.3)] ring-1 ring-white/70">
                    <img src="{{ asset('images/storefront/categories/apparel.webp') }}" alt="" width="400" height="400" loading="lazy" decoding="async" class="aspect-square size-full object-cover">
                </div>
                <div class="sup-bob absolute -bottom-4 left-4 flex items-center gap-3 rounded-2xl bg-white/95 px-4 py-3 shadow-[0_18px_36px_-14px_rgb(15_23_42/0.25)] ring-1 ring-brand-100 backdrop-blur sm:-left-6">
                    <span class="sup-badge-icon grid size-10 place-items-center rounded-xl bg-brand-100 text-brand-700">
                        @svg('heroicon-o-shield-check', 'size-5', ['aria-hidden' => 'true'])
                    </span>
                    <span class="text-sm leading-tight">
                        <strong class="block font-semibold text-[#0b2542]">Reviewed before live</strong>
                        <span class="text-slate-500">Every showroom is verified</span>
                    </span>
                </div>
            </div>
        </div>
    </section>
</x-layouts::app>

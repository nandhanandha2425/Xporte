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
        <section id="home-products" aria-labelledby="products-heading" class="mx-auto max-w-7xl scroll-mt-16 px-4 pt-12 sm:px-6 sm:pt-16 lg:px-8">
            <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
                <h2 id="products-heading" class="text-3xl font-bold tracking-[-0.04em] text-slate-950 sm:text-4xl">{{ $featuredOnly ? 'Featured products' : 'Products to explore' }}</h2>
                <a href="{{ route('storefront.products.index') }}" wire:navigate.hover class="inline-flex min-h-11 items-center gap-2 rounded-md text-sm font-semibold text-brand-700 hover:underline">
                    View all products
                    @svg('heroicon-o-arrow-right', 'size-4', ['aria-hidden' => 'true'])
                </a>
            </div>
            <nav aria-label="Sort products on the homepage" class="mt-3 flex flex-wrap gap-1 border-b border-slate-200">
                @foreach ($productSortOptions as $sort => $label)
                    <a href="{{ route('home', $sort === 'recommended' ? [] : ['products' => $sort]) }}#home-products"
                        @if ($productSort === $sort) aria-current="true" @endif
                        @class(['inline-flex min-h-11 items-center rounded-t-md border-b-2 px-3 text-sm font-semibold transition-colors', 'border-brand-700 text-brand-800' => $productSort === $sort, 'border-transparent text-slate-600 hover:text-brand-800' => $productSort !== $sort])>
                        {{ $label }}
                    </a>
                @endforeach
            </nav>
            <ul class="mt-5 grid grid-cols-2 gap-3 sm:gap-5 lg:grid-cols-4">
                @foreach ($products as $product)
                    <li class="min-w-0"><x-storefront.product-card :product="$product" /></li>
                @endforeach
            </ul>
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

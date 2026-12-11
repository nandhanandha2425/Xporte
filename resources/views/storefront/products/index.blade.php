@php
    /**
     * @var \Illuminate\Pagination\LengthAwarePaginator $products
     * @var \App\Domain\Catalog\PublicCategoryData|null $landingCategory
     * @var \App\Enums\OfferingType|null $landingOffering
     * @var \Closure(array<string, string>): string $pageUrl
     */
    $clearFilters = $pageUrl(array_intersect_key($filters, array_flip(['q', 'sort'])));
    $canonicalUrl = $pageUrl($indexable && $products->currentPage() > 1 ? ['page' => $products->currentPage()] : []);
    $hasSearch = isset($filters['q']);
    $terms = $showPrices ? 'minimum orders, lead times and indicative prices' : 'minimum orders and lead times';
    $description = match (true) {
        $landingCategory !== null => $landingCategory->seoDescription ?? $landingCategory->description
            ?? 'Source '.\Illuminate\Support\Str::lower($landingCategory->name).' from suppliers. Compare '.$terms.', then request one quotation.',
        $landingOffering !== null => $landingOffering->summary().' Compare '.$terms.', then request one quotation.',
        default => 'Explore published products by category, supplier verification, offering type'.($showPrices ? ', price' : '').' and minimum order quantity.',
    };
    $pageTitle = $landingCategory?->seoTitle ?? $heading;

    // How each sourcing type works, for the introduction on its page.
    $offeringGuide = [
        'white_labeling' => [
            ['heroicon-o-swatch', 'Choose a base product', 'Tell us how it should carry your brand: logo, labels or packaging.'],
            ['heroicon-o-beaker', 'Confirm samples and terms', 'Suppliers confirm customization options, sample charges and the minimum order.'],
            ['heroicon-o-chat-bubble-left-right', 'One quotation, one team', 'Our marketplace team coordinates samples, the quotation and production.'],
        ],
        'pre_order' => [
            ['heroicon-o-calendar-days', 'Reserve ahead of production', 'Secure quantities before the next production run.'],
            ['heroicon-o-clock', 'Know the timeline', 'Each listing shows when production starts and the estimated delivery.'],
            ['heroicon-o-check-badge', 'Capacity confirmed for you', 'Our team confirms remaining capacity and terms with the supplier.'],
        ],
        'ready_to_ship' => [
            ['heroicon-o-cube', 'Stock on hand', 'Listings show available stock, so you know what can ship now.'],
            ['heroicon-o-truck', 'Shorter lead times', 'Dispatch in days rather than weeks once your order is confirmed.'],
            ['heroicon-o-document-text', 'Quotes for your quantity', 'Ask for the quantity you need; our team confirms availability and price.'],
        ],
    ];
@endphp

<x-layouts::app :title="$pageTitle">
    <x-slot:meta>
        <x-storefront.seo :title="$pageTitle" :description="$description" :canonical="$canonicalUrl" :indexable="$indexable" :breadcrumbs="$breadcrumbs" />
    </x-slot:meta>

    @php
        $bannerImage = match (true) {
            $landingCategory !== null && file_exists(public_path('images/storefront/categories/'.$landingCategory->slug.'.webp')) => 'images/storefront/categories/'.$landingCategory->slug.'.webp',
            $landingOffering !== null => 'images/storefront/sourcing-warehouse.webp',
            default => 'images/storefront/showroom-hero.webp',
        };
    @endphp
    <div class="pbanner relative isolate overflow-hidden bg-[#071524] text-white">
        <img src="{{ asset($bannerImage) }}" alt="" width="1536" height="1024" fetchpriority="high" decoding="async" class="pbanner-img absolute inset-0 -z-30 h-full w-full object-cover object-[center_35%]">
        <div aria-hidden="true" class="absolute inset-0 -z-20 bg-gradient-to-r from-[#071524] via-[#071524]/80 to-[#071524]/20"></div>
        <div aria-hidden="true" class="absolute inset-0 -z-20 bg-gradient-to-t from-[#071524] via-transparent to-[#071524]/40"></div>
        <div aria-hidden="true" class="pbanner-orb pbanner-orb-a"></div>
        <div aria-hidden="true" class="pbanner-orb pbanner-orb-b"></div>
        <div aria-hidden="true" class="absolute inset-0 -z-10 bg-[linear-gradient(rgb(255_255_255/0.04)_1px,transparent_1px),linear-gradient(90deg,rgb(255_255_255/0.04)_1px,transparent_1px)] [background-size:56px_56px] [mask-image:linear-gradient(to_right,black,transparent_75%)]"></div>
        <div class="mx-auto max-w-7xl px-4 pt-5 pb-7 sm:px-6 sm:pt-6 sm:pb-9 lg:px-8 lg:pb-10">
            <x-storefront.breadcrumbs :items="$breadcrumbs" dark class="pbanner-in mb-3" />
            @if ($landingCategory === null && $landingOffering === null)
                <nav aria-label="Browse marketplace" class="pbanner-in mb-4 flex w-fit items-center rounded-full border border-white/20 bg-white/10 p-1 text-sm font-semibold backdrop-blur-md [animation-delay:80ms]">
                    <a href="{{ $pageUrl($filters) }}" aria-current="page" class="inline-flex min-h-11 items-center rounded-full bg-gradient-to-br from-brand-500 to-brand-700 px-5 text-white shadow-lg shadow-black/30">Products</a>
                    <a href="{{ route('storefront.suppliers.index', array_intersect_key($filters, array_flip(['q', 'category', 'verified', 'certification']))) }}" class="inline-flex min-h-11 items-center rounded-full px-5 text-slate-200 transition-colors hover:text-white" wire:navigate>Suppliers</a>
                </nav>
            @endif
            <div @class(['grid gap-x-10', 'lg:grid-cols-[1fr_1.2fr] lg:items-center' => $landingOffering !== null && ! $hasSearch])>
            <div class="min-w-0 max-w-3xl">
                    <p class="pbanner-in mb-2 inline-flex items-center gap-2 text-xs font-bold tracking-[0.2em] text-brand-200 uppercase [animation-delay:140ms]">
                        <span class="h-px w-8 bg-brand-500" aria-hidden="true"></span>
                        @if ($landingOffering !== null && ! $hasSearch) Sourcing type @elseif ($landingCategory !== null) Category @else XPORTE catalogue @endif
                    </p>
                    <h1 class="pbanner-in text-3xl leading-[1.05] font-extrabold tracking-tight wrap-anywhere sm:text-4xl lg:text-5xl [animation-delay:200ms]">{{ $heading }}</h1>
                    @unless ($hasSearch)
                        <p class="pbanner-in mt-3 max-w-2xl text-base leading-relaxed text-slate-200 [animation-delay:280ms]">
                            @if ($landingCategory !== null)
                                {{ $landingCategory->description ?? 'Products in '.$landingCategory->name.' from suppliers on the marketplace.' }}
                            @elseif ($landingOffering !== null)
                                {{ $landingOffering->summary() }} Compare {{ $terms }}, then request one quotation.
                            @else
                                {{ $showPrices ? 'Find products by offering type, price, and minimum order.' : 'Find products by offering type and minimum order.' }}
                            @endif
                        </p>
                    @endunless
                    <ul class="pbanner-in mt-4 flex flex-wrap gap-2.5 text-sm font-medium [animation-delay:360ms]">
                        <li class="inline-flex items-center gap-2 rounded-full border border-white/20 bg-white/10 px-3.5 py-1.5 backdrop-blur-md">
                            @svg('heroicon-o-cube', 'size-4 text-brand-200', ['aria-hidden' => 'true'])
                            <span><strong class="font-bold tabular-nums">{{ \App\Support\Storefront\Formats::number($products->total()) }}</strong> {{ Str::plural('product', $products->total()) }}</span>
                        </li>
                        <li class="inline-flex items-center gap-2 rounded-full border border-white/20 bg-white/10 px-3.5 py-1.5 backdrop-blur-md">
                            @svg('heroicon-o-shield-check', 'size-4 text-brand-200', ['aria-hidden' => 'true'])
                            Verified suppliers
                        </li>
                        <li class="inline-flex items-center gap-2 rounded-full border border-white/20 bg-white/10 px-3.5 py-1.5 backdrop-blur-md">
                            @svg('heroicon-o-chat-bubble-left-right', 'size-4 text-brand-200', ['aria-hidden' => 'true'])
                            One quotation, one team
                        </li>
                    </ul>
                </div>
                @if ($landingOffering !== null && ! $hasSearch)
                    <ol class="mt-6 grid gap-2.5 lg:mt-0">
                        @foreach ($offeringGuide[$landingOffering->value] as [$icon, $title, $text])
                            <li class="pbanner-in flex items-center gap-3 rounded-2xl border border-white/15 bg-white/[0.07] px-3.5 py-3 backdrop-blur-md [animation-delay:440ms]">
                                <span class="grid size-9 shrink-0 place-items-center rounded-xl bg-gradient-to-br from-brand-500 to-brand-700 text-white shadow-lg shadow-black/30">
                                    @svg($icon, 'size-5', ['aria-hidden' => 'true'])
                                </span>
                                <span class="min-w-0">
                                    <span class="block text-sm font-semibold text-white">{{ $title }}</span>
                                    <span class="mt-0.5 block text-xs leading-snug text-slate-300 sm:text-[0.8rem]">{{ $text }}</span>
                                </span>
                            </li>
                        @endforeach
                    </ol>
                @endif
            </div>

            @if ($subcategories !== [])
                <ul aria-label="Subcategories" class="pbanner-in mt-4 flex flex-wrap gap-2 [animation-delay:440ms]">
                    @foreach ($subcategories as $subcategory)
                        <li>
                            <a href="{{ route('storefront.categories.show', ['slug' => $subcategory->slug]) }}" class="inline-flex min-h-11 items-center rounded-full border border-white/20 bg-white/10 px-4 text-sm font-medium text-white backdrop-blur-md transition hover:border-brand-500 hover:bg-brand-600 motion-reduce:transition-none" wire:navigate.hover>{{ $subcategory->name }}</a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    </div>

    <div class="listing-surface relative isolate overflow-hidden">
    <div aria-hidden="true" class="listing-orb"></div>
    <div class="mx-auto grid max-w-7xl gap-6 px-4 py-8 sm:px-6 sm:py-10 lg:grid-cols-[15rem_minmax(0,1fr)] lg:px-8">
        <aside aria-labelledby="desktop-filter-heading" class="hidden self-start overflow-visible rounded-2xl border border-slate-200 bg-white p-5 shadow-sm shadow-slate-900/5 lg:block">
            <div class="mb-5 flex items-center justify-between gap-2 border-b border-slate-100 pb-4">
                <h2 id="desktop-filter-heading" class="flex items-center gap-2 text-base font-bold">
                    <span class="grid size-8 place-items-center rounded-lg bg-brand-50 text-brand-700">@svg('heroicon-o-funnel', 'size-4', ['aria-hidden' => 'true'])</span>
                    Filters
                    @if ($chips !== [])
                        <span class="rounded-full bg-brand-600 px-2 py-0.5 text-xs font-bold text-white tabular-nums">{{ count($chips) }}</span>
                    @endif
                </h2>
                @if ($chips !== [])
                    <a href="{{ $clearFilters }}" class="text-sm font-semibold text-brand-700 hover:underline" wire:navigate>Clear all</a>
                @endif
            </div>
            @include('storefront.products.listing.filters', ['filterId' => 'desktop-filter', 'filtersSheet' => false])
        </aside>

        <section aria-labelledby="listing-results" class="min-w-0">
            <div class="relative z-20 mb-5 flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-slate-200/80 bg-white/80 px-4 py-3 shadow-sm shadow-slate-900/[0.03] backdrop-blur sm:px-5">
                <div>
                    <h2 id="listing-results" class="text-base font-bold text-slate-900 sm:text-lg">{{ \App\Support\Storefront\Formats::number($products->total()) }} {{ Str::plural('product', $products->total()) }}</h2>
                    @if ($showPrices && $products->isNotEmpty())
                        <p class="mt-0.5 text-xs text-slate-500">Indicative prices per unit, excluding GST</p>
                        <x-storefront.currency-note class="mt-0.5" />
                    @endif
                </div>

                <div class="flex items-center gap-2">
                    <button type="button" data-dialog-open="listing-filters" aria-haspopup="dialog" class="inline-flex h-11 cursor-pointer items-center gap-2 rounded-xl border border-slate-200 bg-slate-50 px-3.5 text-sm font-semibold transition hover:border-brand-500 hover:bg-brand-50 lg:hidden">
                        @svg('heroicon-o-adjustments-horizontal', 'size-4 text-brand-600', ['aria-hidden' => 'true'])
                        Filters
                        @if ($chips !== [])
                            <span class="rounded-full bg-brand-600 px-1.5 py-0.5 text-xs font-bold text-white">{{ count($chips) }}</span>
                        @endif
                    </button>

                    <form method="get" action="{{ $pageUrl() }}" class="flex items-center gap-2" aria-label="Sort products" data-autosubmit>
                        @foreach (array_diff_key($filters, ['sort' => true]) as $key => $value)
                            <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                        @endforeach
                        <label for="listing-sort" class="sr-only">Sort by</label>
                        <div class="fpick-sort">
                            <select id="listing-sort" name="sort" data-picker data-picker-prefix="Sort by" class="h-11 max-w-[9rem] rounded-xl border border-slate-200 bg-slate-50 px-2.5 text-sm text-slate-900 sm:max-w-none">
                                @foreach ($sortOptions as $value => $label)
                                    <option value="{{ $value }}" @selected(($filters['sort'] ?? 'recommended') === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <button type="submit" data-autosubmit-button class="size-11 cursor-pointer rounded-lg border border-slate-300 bg-white text-sm font-semibold hover:bg-slate-100" aria-label="Apply sort">Sort</button>
                    </form>
                </div>
            </div>

            @if ($chips !== [])
                <ul aria-label="Active filters" data-product-grid class="mb-5 flex flex-wrap gap-2">
                    @foreach ($chips as $key => $label)
                        <li class="min-w-0"><a href="{{ $pageUrl(array_diff_key($filters, [$key => true])) }}" aria-label="Remove filter {{ $label }}" class="product-filter-chip inline-flex min-h-11 max-w-full items-center gap-2 rounded-full border border-brand-200 bg-brand-50 px-3 text-xs font-semibold wrap-anywhere text-brand-800 hover:bg-brand-100" wire:navigate>{{ $label }} <span aria-hidden="true" class="shrink-0 text-base">&times;</span></a></li>
                    @endforeach
                </ul>
            @endif

            @if ($invalidPriceRange)
                <p role="alert" class="mb-4 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-800">Enter a maximum price at or above the minimum price.</p>
            @endif

            @if ($products->isEmpty())
                <div class="grid min-h-72 place-items-center rounded-xl border border-slate-200 bg-white px-5 py-12 text-center">
                    <div class="max-w-sm">
                        <h3 class="text-lg font-bold tracking-tight text-slate-950">{{ $filters === [] ? 'No products available yet' : 'No matching products' }}</h3>
                        <p class="mt-2 text-sm leading-6 text-slate-600">{{ $filters === [] ? 'Send a sourcing request if you already know what you need.' : 'Try a different search term or clear filters to see more products.' }}</p>
                        @if ($filters === [])
                            <a href="{{ route('storefront.quote') }}" data-quote-trigger class="mt-5 inline-flex min-h-11 items-center rounded-lg bg-brand-700 px-4 text-sm font-semibold text-white hover:bg-brand-800">Request a quote</a>
                        @else
                            <a href="{{ $pageUrl() }}" class="mt-5 inline-flex min-h-11 items-center rounded-lg border border-slate-300 px-4 text-sm font-semibold hover:bg-slate-50" wire:navigate>Clear filters</a>
                        @endif
                    </div>
                </div>
            @else
                <div data-product-grid class="grid grid-cols-1 gap-3 min-[360px]:grid-cols-2 sm:gap-4 xl:grid-cols-3 2xl:grid-cols-4">
                    @foreach ($products as $product)
                        <x-storefront.product-card :product="$product" :offering="$product->offerings[0] ?? null" :show-prices="$showPrices" :prioritize-image="$loop->first" />
                    @endforeach
                </div>
                @if ($products->hasPages())
                    <div class="mt-8">{{ $products->links() }}</div>
                @endif
            @endif
        </section>
    </div>
    </div>

    <dialog id="listing-filters" aria-labelledby="listing-filters-title" class="fixed inset-x-0 top-auto bottom-0 m-0 max-h-[85dvh] w-full max-w-none overscroll-contain rounded-t-2xl bg-white p-0 text-slate-900 shadow-2xl backdrop:bg-slate-950/50 lg:hidden">
        <div class="sticky top-0 z-10 flex items-center justify-between gap-3 border-b border-slate-200 bg-white px-5 py-3">
            <h2 id="listing-filters-title" class="text-lg font-bold">Filters</h2>
            <button type="button" data-dialog-close aria-label="Close filters" class="grid size-11 cursor-pointer place-items-center rounded-lg text-2xl leading-none text-slate-700 hover:bg-slate-100" autofocus>&times;</button>
        </div>
        <div class="px-5 py-5">
            @include('storefront.products.listing.filters', ['filterId' => 'mobile-filter', 'filtersSheet' => true])
        </div>
        <div class="sticky bottom-0 flex items-center gap-3 border-t border-slate-200 bg-white px-5 pt-3 pb-[max(0.75rem,env(safe-area-inset-bottom))]">
            @if ($chips !== [])
                <a href="{{ $clearFilters }}" class="grid min-h-11 min-w-20 shrink-0 place-items-center px-3 text-sm font-semibold text-brand-700 hover:underline" wire:navigate>Clear all</a>
            @endif
            <button type="submit" form="product-filter-form" class="min-h-11 flex-1 cursor-pointer rounded-lg bg-brand-700 px-4 text-sm font-semibold text-white hover:bg-brand-800">Apply filters</button>
        </div>
    </dialog>
</x-layouts::app>

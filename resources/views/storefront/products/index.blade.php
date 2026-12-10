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

    <div class="border-b border-slate-200 bg-white">
        <div class="mx-auto max-w-7xl px-4 py-6 sm:px-6 sm:py-8 lg:px-8">
            <x-storefront.breadcrumbs :items="$breadcrumbs" class="mb-4" />
            @if ($landingCategory === null && $landingOffering === null)
                <nav aria-label="Browse marketplace" class="mb-5 flex w-fit items-center rounded-xl border border-slate-200 bg-slate-50 p-1 text-sm font-semibold">
                    <a href="{{ $pageUrl($filters) }}" aria-current="page" class="inline-flex min-h-11 items-center rounded-lg bg-white px-4 text-brand-800 shadow-sm">Products</a>
                    <a href="{{ route('storefront.suppliers.index', array_intersect_key($filters, array_flip(['q', 'category', 'verified', 'certification']))) }}" class="inline-flex min-h-11 items-center rounded-lg px-4 text-slate-600 hover:text-brand-800" wire:navigate>Suppliers</a>
                </nav>
            @endif
            <div class="min-w-0">
                @if ($landingOffering !== null && ! $hasSearch)
                    <p class="mb-2 text-xs font-bold tracking-[0.14em] text-brand-700 uppercase">Sourcing type</p>
                @endif
                <h1 class="text-3xl font-bold tracking-tight wrap-anywhere text-slate-950 sm:text-4xl">{{ $heading }}</h1>
                @unless ($hasSearch)
                    <p class="mt-2 max-w-3xl text-sm leading-6 text-slate-600 sm:text-base">
                        @if ($landingCategory !== null)
                            {{ $landingCategory->description ?? 'Products in '.$landingCategory->name.' from suppliers on the marketplace.' }}
                        @elseif ($landingOffering !== null)
                            {{ $landingOffering->summary() }} Compare {{ $terms }}, then request one quotation.
                        @else
                            {{ $showPrices ? 'Find products by offering type, price, and minimum order.' : 'Find products by offering type and minimum order.' }}
                        @endif
                    </p>
                @endunless
            </div>

            @if ($landingOffering !== null && ! $hasSearch)
                <ol class="mt-6 grid gap-3 sm:grid-cols-3 sm:gap-4">
                    @foreach ($offeringGuide[$landingOffering->value] as [$icon, $title, $text])
                        <li class="flex gap-3 rounded-xl border border-slate-200 bg-slate-50 p-4">
                            <span class="grid size-10 shrink-0 place-items-center rounded-lg bg-white text-brand-700 shadow-sm">
                                @svg($icon, 'size-5', ['aria-hidden' => 'true'])
                            </span>
                            <span class="min-w-0">
                                <span class="block text-sm font-semibold text-slate-900">{{ $title }}</span>
                                <span class="mt-1 block text-sm leading-snug text-slate-600">{{ $text }}</span>
                            </span>
                        </li>
                    @endforeach
                </ol>
            @endif

            @if ($subcategories !== [])
                <ul aria-label="Subcategories" class="mt-5 flex flex-wrap gap-2">
                    @foreach ($subcategories as $subcategory)
                        <li>
                            <a href="{{ route('storefront.categories.show', ['slug' => $subcategory->slug]) }}" class="product-filter-chip inline-flex min-h-11 items-center rounded-full border border-slate-200 bg-white px-3.5 text-sm font-medium text-slate-700 hover:border-brand-200 hover:bg-brand-50 hover:text-brand-800" wire:navigate.hover>{{ $subcategory->name }}</a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    </div>

    <div class="mx-auto grid max-w-7xl gap-6 px-4 py-6 sm:px-6 sm:py-8 lg:grid-cols-[15rem_minmax(0,1fr)] lg:px-8">
        <aside aria-labelledby="desktop-filter-heading" class="hidden self-start rounded-xl border border-slate-200 bg-white p-5 lg:block">
            <div class="mb-5 flex items-center justify-between gap-2 border-b border-slate-200 pb-4">
                <h2 id="desktop-filter-heading" class="text-base font-bold">Filters</h2>
                @if ($chips !== [])
                    <a href="{{ $clearFilters }}" class="text-sm font-semibold text-brand-700 hover:underline" wire:navigate>Clear all</a>
                @endif
            </div>
            @include('storefront.products.listing.filters', ['filterId' => 'desktop-filter', 'filtersSheet' => false])
        </aside>

        <section aria-labelledby="listing-results" class="min-w-0">
            <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 id="listing-results" class="text-sm font-semibold text-slate-800 sm:text-base">{{ \App\Support\Storefront\Formats::number($products->total()) }} {{ Str::plural('product', $products->total()) }}</h2>
                    @if ($showPrices && $products->isNotEmpty())
                        <p class="mt-0.5 text-xs text-slate-600">Indicative prices per unit, excluding GST</p>
                        <x-storefront.currency-note class="mt-0.5" />
                    @endif
                </div>

                <div class="flex items-center gap-2">
                    <button type="button" data-dialog-open="listing-filters" aria-haspopup="dialog" class="inline-flex h-11 cursor-pointer items-center gap-2 rounded-lg border border-slate-300 bg-white px-3 text-sm font-semibold hover:bg-slate-100 lg:hidden">
                        @svg('heroicon-o-adjustments-horizontal', 'size-4', ['aria-hidden' => 'true'])
                        Filters
                        @if ($chips !== [])
                            <span class="rounded-full bg-brand-50 px-1.5 py-0.5 text-xs font-bold text-brand-800">{{ count($chips) }}</span>
                        @endif
                    </button>

                    <form method="get" action="{{ $pageUrl() }}" class="flex items-center gap-2" aria-label="Sort products" data-autosubmit>
                        @foreach (array_diff_key($filters, ['sort' => true]) as $key => $value)
                            <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                        @endforeach
                        <label for="listing-sort" class="sr-only">Sort by</label>
                        <select id="listing-sort" name="sort" class="h-11 max-w-[9rem] rounded-lg border border-slate-300 bg-white px-2.5 text-sm text-slate-900 sm:max-w-none">
                            @foreach ($sortOptions as $value => $label)
                                <option value="{{ $value }}" @selected(($filters['sort'] ?? 'recommended') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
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
                <div data-product-grid class="grid grid-cols-1 gap-3 min-[360px]:grid-cols-2 sm:gap-4 xl:grid-cols-3">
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

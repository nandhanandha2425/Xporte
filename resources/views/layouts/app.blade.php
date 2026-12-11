@props(['title' => null])
@php
    $user = auth()->user();
    $usesLivewire = request()->routeIs('login', 'register', 'password.*', 'verification.notice', 'account');
    $siteName = app(\App\Settings\GeneralSettings::class)->site_name ?: config('app.name');
    $pageTitle = filled($title) ? $title.' · '.$siteName : $siteName.' · B2B sourcing made simple';
    $isProduct = request()->routeIs('storefront.products.show');
    $isPreview = request()->routeIs('products.preview');
    $hasWishlist = $user === null || $user->isCustomer();
    $searchQuery = request()->routeIs('storefront.products.index') && is_string(request()->query('q'))
        ? mb_substr(request()->query('q'), 0, 120)
        : '';
    $searchCategory = match (true) {
        request()->routeIs('storefront.categories.show') => (string) request()->route('slug'),
        request()->routeIs('storefront.products.index') && is_string(request()->query('category')) => request()->query('category'),
        default => '',
    };
    $offeringSlug = request()->routeIs('storefront.offerings.show') ? (string) request()->route('offering') : null;
    // Categories for the search scope and the menu. The search service is shared across the request, so listing pages
    // reuse the same query.
    $menuCategories = $isPreview ? [] : app(\App\Domain\Catalog\ProductSearch::class)->categoryTree();
    $menuCovers = $menuCategories === [] ? [] : app(\App\Domain\Catalog\ProductSearch::class)->categoryCovers();
    $accountHref = match (true) {
        $user === null => route('login'),
        $user->isVendor() => url('/vendor'),
        $user->isStaff() => url('/admin'),
        default => route('account'),
    };
    $accountLabel = match (true) {
        $user === null => 'Sign in',
        $user->isVendor() => 'Supplier Centre',
        $user->isStaff() => 'Admin',
        default => 'Account',
    };
    $general = app(\App\Settings\GeneralSettings::class);
    // Contact lines only for details an admin has filled in (Settings > Brand): email, phone and address.
    $footerContact = array_values(array_filter([
        filled($general->support_email) ? ['heroicon-o-envelope', $general->support_email, 'mailto:'.$general->support_email] : null,
        filled($general->support_phone) ? ['heroicon-o-phone', $general->support_phone, 'tel:'.preg_replace('/[^0-9+]/', '', $general->support_phone)] : null,
        ($address = trim(implode(', ', array_filter([$general->address_line1, $general->address_line2, trim(implode(' ', array_filter([$general->city, $general->pincode])))])))) !== '' ? ['heroicon-o-map-pin', $address, null] : null,
    ]));
    $footerLinks = [
        'Buyers' => [
            [route('storefront.products.index'), 'All products'],
            [route('storefront.categories.index'), 'Categories'],
            [route('storefront.suppliers.index'), 'Showrooms'],
            [route('home').'#how-it-works', 'How sourcing works'],
            [route('storefront.quote'), 'Request a quote'],
            ...($hasWishlist ? [[route('storefront.wishlist'), 'Wishlist']] : []),
        ],
        'Sourcing' => array_map(
            fn (\App\Enums\OfferingType $type): array => [route('storefront.offerings.show', ['offering' => $type->slug()]), $type->getLabel()],
            \App\Enums\OfferingType::cases(),
        ),
        'Suppliers' => [
            [route('storefront.become-supplier'), 'Become a supplier'],
            [url('/vendor/login'), 'Supplier sign in'],
        ],
        'Company' => [
            [route('storefront.about'), 'About us'],
            [route('storefront.contact'), 'Contact us'],
            [route('storefront.faqs'), 'FAQs'],
        ],
    ];
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full bg-slate-50">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $pageTitle }}</title>
    @if (Vite::isRunningHot() || is_file(public_path('build/manifest.json')))
        @php($faviconUrl = rescue(fn () => Vite::asset('resources/images/xporte-icon.png'), null, report: false))
        @if ($faviconUrl)
            <link rel="icon" type="image/png" href="{{ $faviconUrl }}" sizes="128x128">
        @endif
    @endif
    @isset($meta)
        {{ $meta }}
    @endisset
    @if (app()->environment('local') && Vite::isRunningHot())
        <meta property="csp-nonce" nonce="{{ Vite::cspNonce() }}">
    @endif
    @if (! Vite::isRunningHot() && is_file(public_path('build/manifest.json')))
        @php($interFontUrl = rescue(fn () => Vite::asset('resources/fonts/InterVariable.woff2'), null, report: false))
        @if ($interFontUrl)
            <link rel="preload" href="{{ $interFontUrl }}" as="font" type="font/woff2" crossorigin>
        @endif
    @endif
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @if ($usesLivewire)
        @livewireStyles
    @endif
</head>
<body @class(['flex min-h-full flex-col font-sans text-slate-900 antialiased', 'storefront-mobile-layout' => ! $isPreview, 'storefront-product-layout' => $isProduct])>
    <a href="#main" class="sr-only focus:not-sr-only focus:absolute focus:left-4 focus:top-4 focus:z-50 focus:rounded-lg focus:bg-white focus:px-4 focus:py-2 focus:shadow">Skip to content</a>

    @unless ($isPreview)
        {{-- A slim announcement strip: messages take turns (CSS only), and it scrolls away while the header stays. --}}
        <div class="storefront-topbar hidden bg-[#071a2e] text-slate-200 md:block">
            <div class="mx-auto flex h-9 max-w-7xl items-center justify-between gap-6 px-4 text-xs sm:px-6 lg:px-8">
                <div class="storefront-ticker relative h-5 min-w-0 flex-1" role="group" aria-label="Highlights">
                    @foreach ([
                        ['heroicon-o-shield-check', 'Verified supplier showrooms, reviewed before they go live'],
                        ['heroicon-o-beaker', 'Samples, pre-orders and custom manufacturing'],
                        ['heroicon-o-chat-bubble-left-right', 'One team manages your quotation, start to finish'],
                    ] as [$icon, $message])
                        <p class="storefront-ticker-item absolute inset-0 flex items-center gap-2 truncate">
                            @svg($icon, 'size-4 shrink-0 text-brand-200', ['aria-hidden' => 'true'])
                            <span class="truncate">{{ $message }}</span>
                        </p>
                    @endforeach
                </div>
                <nav aria-label="Quick links" class="hidden shrink-0 items-center gap-5 sm:flex">
                    <a href="{{ route('storefront.faqs') }}" class="transition-colors hover:text-white" wire:navigate.hover>FAQs</a>
                    <a href="{{ route('storefront.contact') }}" class="transition-colors hover:text-white" wire:navigate.hover>Contact us</a>
                </nav>
            </div>
        </div>
    @endunless

    <header class="storefront-header relative z-30 border-b border-slate-200 lg:sticky lg:top-0" data-site-header>
        <div class="mx-auto flex max-w-7xl flex-wrap items-center gap-x-3 gap-y-2.5 px-4 py-2.5 sm:px-6 lg:flex-nowrap lg:gap-8 lg:px-8 lg:py-[var(--header-py)]">
            <a href="{{ route('home') }}" class="storefront-logo flex min-h-11 min-w-0 shrink-0 items-center" wire:navigate>
                <img src="{{ asset('images/brand/xporte-logo.png') }}" alt="{{ $siteName }}" width="660" height="174" class="h-9 w-auto shrink-0 object-contain sm:h-11 lg:h-[var(--logo-h)]">
            </a>

            @unless ($isPreview)
                <form method="get" action="{{ route('storefront.products.index') }}" role="search" aria-label="Products and suppliers" data-site-search data-placeholders="{{ json_encode(array_values(array_filter([...collect($menuCategories)->take(3)->map(fn ($group) => 'Search '.\Illuminate\Support\Str::lower($group['category']->name))->all(), 'Search supplier showrooms', 'Search custom manufacturing']))) }}" data-suggest-url="{{ route('api.v1.search.suggest') }}" class="storefront-search order-last flex w-full min-w-0 lg:order-none lg:max-w-2xl lg:flex-1">
                    @if ($menuCategories !== [])
                        {{-- Plain PHP tags on purpose: Blade pairs a block directive with the inline ones used elsewhere in this file. --}}
                        <?php
                            // The label for the current scope: a category page searches within that category.
                            $scopeLabel = 'All categories';
                            foreach ($menuCategories as $group) {
                                if ($searchCategory === $group['category']->slug) {
                                    $scopeLabel = $group['category']->name;
                                }
                                foreach ($group['children'] as $child) {
                                    if ($searchCategory === $child->slug) {
                                        $scopeLabel = $child->name;
                                    }
                                }
                            }
                        ?>
                        {{-- Without JavaScript this is a plain select; with it, app.js swaps in the picture picker below. --}}
                        <div class="storefront-scope relative hidden shrink-0 lg:block" data-scope>
                            <label for="site-search-category" class="sr-only">Search in</label>
                            <select id="site-search-category" name="category" class="storefront-scope-select h-11 w-44 cursor-pointer truncate rounded-l-xl border border-r-0 border-slate-300 bg-white pr-8 pl-3 text-sm text-slate-700">
                                <option value="">All categories</option>
                                @foreach ($menuCategories as $group)
                                    <option value="{{ $group['category']->slug }}" @selected($searchCategory === $group['category']->slug)>{{ $group['category']->name }}</option>
                                    @foreach ($group['children'] as $child)
                                        <option value="{{ $child->slug }}" @selected($searchCategory === $child->slug)>&nbsp;&nbsp;&nbsp;{{ $child->name }}</option>
                                    @endforeach
                                @endforeach
                            </select>
                            <button type="button" data-scope-button hidden aria-haspopup="listbox" aria-expanded="false" aria-controls="site-scope-panel" class="storefront-scope-button">
                                <span class="storefront-scope-thumb" data-scope-thumb>
                                    @svg('heroicon-o-squares-2x2', 'size-4 text-slate-500', ['aria-hidden' => 'true'])
                                </span>
                                <span class="min-w-0 flex-1 truncate text-left" data-scope-label>{{ $scopeLabel }}</span>
                                @svg('heroicon-o-chevron-down', 'storefront-scope-chevron size-4 shrink-0 text-slate-500', ['aria-hidden' => 'true'])
                            </button>
                            <div id="site-scope-panel" role="listbox" aria-label="Search in" hidden class="storefront-scope-panel" data-scope-panel>
                                <p class="px-3 pt-2 pb-1 text-xs font-bold tracking-[0.14em] text-slate-500 uppercase" aria-hidden="true">Search in</p>
                                <button type="button" role="option" data-value="" data-label="All categories" aria-selected="{{ $searchCategory === '' ? 'true' : 'false' }}" class="storefront-scope-option">
                                    <span class="storefront-scope-thumb storefront-scope-thumb-lg" data-thumb>@svg('heroicon-o-squares-2x2', 'size-5 text-slate-500', ['aria-hidden' => 'true'])</span>
                                    <span class="min-w-0 flex-1 text-left"><span class="block font-semibold text-slate-950">All categories</span><span class="block text-xs text-slate-600">Search everything</span></span>
                                    @svg('heroicon-s-check-circle', 'storefront-scope-check size-5 shrink-0 text-brand-600', ['aria-hidden' => 'true'])
                                </button>
                                @foreach ($menuCategories as $group)
                                    @php($scopeCover = $menuCovers[$group['category']->slug] ?? null)
                                    <button type="button" role="option" data-value="{{ $group['category']->slug }}" data-label="{{ $group['category']->name }}" aria-selected="{{ $searchCategory === $group['category']->slug ? 'true' : 'false' }}" class="storefront-scope-option">
                                        <span class="storefront-scope-thumb storefront-scope-thumb-lg" data-thumb>
                                            @if ($scopeCover)
                                                <img src="{{ $scopeCover['url'] }}" alt="" loading="lazy" decoding="async" width="40" height="40" class="size-full object-cover">
                                            @else
                                                @svg('heroicon-o-squares-2x2', 'size-5 text-slate-500', ['aria-hidden' => 'true'])
                                            @endif
                                        </span>
                                        <span class="min-w-0 flex-1 text-left"><span class="block font-semibold text-slate-950">{{ $group['category']->name }}</span><span class="block truncate text-xs text-slate-600">{{ collect($group['children'])->take(3)->pluck('name')->join(', ') ?: 'Browse products' }}</span></span>
                                        @svg('heroicon-s-check-circle', 'storefront-scope-check size-5 shrink-0 text-brand-600', ['aria-hidden' => 'true'])
                                    </button>
                                @endforeach
                            </div>
                        </div>
                    @endif
                    <div class="relative min-w-0 flex-1">
                        <label for="site-search" class="sr-only">Search products and suppliers</label>
                        @svg('heroicon-o-magnifying-glass', 'pointer-events-none absolute top-1/2 left-3.5 size-5 -translate-y-1/2 text-slate-500', ['aria-hidden' => 'true'])
                        <input id="site-search" name="q" type="search" maxlength="120" value="{{ $searchQuery }}" placeholder="Search products or suppliers" autocomplete="off" enterkeyhint="search"
                            role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="site-search-suggestions"
                            @class(['h-11 w-full border border-r-0 border-slate-300 bg-slate-50 pr-3 pl-11 text-base text-slate-900 placeholder:text-slate-500 focus:bg-white sm:text-sm', 'rounded-l-xl lg:rounded-l-none' => $menuCategories !== [], 'rounded-l-xl' => $menuCategories === []])>
                        <div id="site-search-suggestions" role="listbox" aria-label="Search suggestions" hidden class="storefront-suggestions"></div>
                    </div>
                    <button type="submit" class="inline-flex h-11 shrink-0 cursor-pointer items-center rounded-r-xl bg-slate-900 px-3.5 text-sm font-semibold text-white transition-colors hover:bg-slate-700 motion-reduce:transition-none sm:px-5">
                        @svg('heroicon-o-magnifying-glass', 'size-5 sm:hidden', ['aria-hidden' => 'true'])
                        <span class="sr-only sm:not-sr-only">Search</span>
                    </button>
                </form>
            @endunless

            <div class="ml-auto flex shrink-0 items-center gap-1 sm:gap-3">
                @unless ($isPreview)
                    <x-storefront.currency-switcher id="currency-header" class="hidden lg:flex" />
                @endunless
                @if ($hasWishlist && ! $isPreview)
                    <a href="{{ route('storefront.wishlist') }}" @if (request()->routeIs('storefront.wishlist')) aria-current="page" @endif class="storefront-action storefront-action-heart hidden min-h-11 items-center gap-1.5 rounded-lg px-2.5 text-sm font-medium text-slate-700 hover:text-brand-800 aria-[current=page]:text-brand-800 sm:inline-flex">
                        @svg('heroicon-o-heart', 'size-5 shrink-0', ['aria-hidden' => 'true'])
                        <span class="sr-only xl:not-sr-only">Wishlist</span>
                    </a>
                @endif
                <a href="{{ $accountHref }}" class="storefront-action inline-flex min-h-11 items-center gap-1.5 rounded-lg px-2.5 text-sm font-medium text-slate-700 hover:text-brand-800">
                    @svg('heroicon-o-user', 'size-4 shrink-0', ['aria-hidden' => 'true'])
                    <span>{{ $accountLabel }}</span>
                </a>
                @if (! $isPreview)
                    <a href="{{ route('storefront.quote') }}" data-quote-trigger class="storefront-cta hidden min-h-11 items-center gap-2 rounded-xl bg-brand-700 px-4 text-sm font-semibold whitespace-nowrap text-white transition hover:bg-brand-800 sm:inline-flex">
                        Get Quote
                        @svg('heroicon-o-arrow-up-right', 'size-4 shrink-0', ['aria-hidden' => 'true'])
                    </a>
                @endif
            </div>
        </div>

        @unless ($isPreview)
            <nav aria-label="Main navigation" class="hidden border-t border-slate-100 lg:block">
                <div class="mx-auto flex h-11 max-w-7xl items-center gap-4 px-8 text-sm font-medium text-slate-700 xl:gap-7">
                    @if ($menuCategories !== [])
                        <details class="storefront-mega-menu" data-mega-menu>
                            <summary @class(['storefront-nav-link cursor-pointer list-none gap-1.5', 'font-semibold text-brand-800' => request()->routeIs('storefront.categories.*')])>
                                @svg('heroicon-o-bars-3', 'size-4 shrink-0', ['aria-hidden' => 'true'])
                                All categories
                                @svg('heroicon-o-chevron-down', 'storefront-mega-menu-chevron size-4 shrink-0', ['aria-hidden' => 'true'])
                            </summary>
                            <div class="storefront-mega-menu-panel">
                                <div class="mx-auto grid max-w-7xl gap-8 px-8 py-8 xl:grid-cols-[17rem_minmax(0,1fr)] xl:gap-10">
                                    <div class="storefront-menu-intro hidden xl:block">
                                        <p class="text-xs font-bold tracking-[0.16em] text-brand-700 uppercase">Shop by category</p>
                                        <p class="mt-3 text-2xl leading-tight font-bold tracking-[-0.03em] text-slate-950">Find your next collection</p>
                                        <p class="mt-3 text-sm leading-relaxed text-slate-600">Browse every category, then step inside the showrooms of the suppliers who make them.</p>
                                        <a href="{{ route('storefront.suppliers.index') }}" class="mt-5 inline-flex min-h-11 items-center gap-2 rounded-xl bg-slate-950 px-4 text-sm font-semibold text-white transition hover:bg-slate-800 motion-reduce:transition-none" wire:navigate.hover>
                                            @svg('heroicon-o-building-storefront', 'size-4 shrink-0', ['aria-hidden' => 'true'])
                                            Explore showrooms
                                        </a>
                                    </div>
                                    <ul class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                                        @foreach ($menuCategories as $group)
                                            @php($cover = $menuCovers[$group['category']->slug] ?? null)
                                            <li class="storefront-menu-card group/card min-w-0 rounded-2xl border border-slate-200 bg-white p-3 transition-[border-color,box-shadow,transform] duration-200 hover:-translate-y-0.5 hover:border-brand-200 hover:shadow-lg motion-reduce:transition-none motion-reduce:hover:translate-y-0">
                                                <a href="{{ route('storefront.categories.show', ['slug' => $group['category']->slug]) }}" class="flex items-center gap-3.5 rounded-xl" wire:navigate.hover>
                                                    <span class="relative grid size-16 shrink-0 place-items-center overflow-hidden rounded-xl bg-slate-100 ring-1 ring-slate-900/5">
                                                        @if ($cover)
                                                            <img src="{{ $cover['url'] }}" alt="" loading="lazy" decoding="async" width="64" height="64" class="size-full object-cover transition-transform duration-500 group-hover/card:scale-110 motion-reduce:transition-none motion-reduce:group-hover/card:scale-100">
                                                        @else
                                                            @svg('heroicon-o-squares-2x2', 'size-6 text-slate-400', ['aria-hidden' => 'true'])
                                                        @endif
                                                    </span>
                                                    <span class="min-w-0 flex-1">
                                                        <span class="block text-base leading-tight font-bold text-slate-950 group-hover/card:text-brand-800">{{ $group['category']->name }}</span>
                                                        <span class="mt-0.5 block text-xs text-slate-600">{{ count($group['children']) }} {{ \Illuminate\Support\Str::plural('collection', count($group['children'])) }}</span>
                                                    </span>
                                                    @svg('heroicon-o-arrow-up-right', 'size-4 shrink-0 -translate-x-1 text-slate-400 opacity-0 transition duration-200 group-hover/card:translate-x-0 group-hover/card:text-brand-700 group-hover/card:opacity-100 motion-reduce:transition-none', ['aria-hidden' => 'true'])
                                                </a>
                                                @if ($group['children'] !== [])
                                                    <ul class="mt-3 flex flex-wrap gap-1.5">
                                                        @foreach (array_slice($group['children'], 0, 4) as $child)
                                                            <li><a href="{{ route('storefront.categories.show', ['slug' => $child->slug]) }}" class="inline-flex min-h-8 items-center rounded-full bg-slate-100 px-3 text-xs font-medium text-slate-700 transition-colors hover:bg-brand-50 hover:text-brand-800 motion-reduce:transition-none" wire:navigate.hover>{{ $child->name }}</a></li>
                                                        @endforeach
                                                    </ul>
                                                @endif
                                            </li>
                                        @endforeach
                                        <li class="storefront-menu-card min-w-0">
                                            <a href="{{ route('storefront.categories.index') }}" class="group/all flex h-full min-h-24 items-center justify-between gap-3 rounded-2xl bg-linear-to-br from-brand-600 to-brand-800 p-4 text-white shadow-sm transition hover:shadow-lg motion-reduce:transition-none" wire:navigate.hover>
                                                <span>
                                                    <span class="block text-base font-bold">Browse all categories</span>
                                                    <span class="mt-0.5 block text-xs text-brand-100">See every collection</span>
                                                </span>
                                                <span class="grid size-10 shrink-0 place-items-center rounded-full bg-white/15 transition-transform duration-200 group-hover/all:translate-x-1 motion-reduce:transition-none">
                                                    @svg('heroicon-o-arrow-right', 'size-5', ['aria-hidden' => 'true'])
                                                </span>
                                            </a>
                                        </li>
                                    </ul>
                                </div>
                            </div>
                        </details>
                    @endif
                    <a href="{{ route('storefront.suppliers.index') }}" @if (request()->routeIs('storefront.suppliers.*')) aria-current="page" @endif class="storefront-nav-link" wire:navigate.hover>Showrooms</a>
                    <a href="{{ route('storefront.products.index') }}" @if (request()->routeIs('storefront.products.index')) aria-current="page" @endif class="storefront-nav-link" wire:navigate.hover>Products</a>
                    @foreach (\App\Enums\OfferingType::cases() as $sourcingType)
                        <a href="{{ route('storefront.offerings.show', ['offering' => $sourcingType->slug()]) }}" @if ($offeringSlug === $sourcingType->slug()) aria-current="page" @endif class="storefront-nav-link" wire:navigate.hover>{{ $sourcingType->getLabel() }}</a>
                    @endforeach
                    <a href="{{ route('home') }}#how-it-works" class="storefront-nav-link hidden xl:inline-flex">How it works</a>
                    <a href="{{ route('storefront.become-supplier') }}" @if (request()->routeIs('storefront.become-supplier')) aria-current="page" @endif class="storefront-nav-link ml-auto text-slate-600 aria-[current=page]:text-brand-800" wire:navigate.hover>Become a supplier</a>
                </div>
            </nav>
        @endunless
    </header>

    @unless ($isPreview)
        {{-- Reading progress (ux-global.js): a slim brand line under the sticky header. --}}
        <div class="ux-scroll-progress" data-ux-scroll-progress aria-hidden="true"><span class="ux-scroll-progress-bar"></span></div>
    @endunless

    @if (session('status'))
        <div role="status" class="ux-flash border-b border-emerald-200 bg-emerald-50">
            <p class="mx-auto max-w-7xl px-4 py-3 text-sm text-emerald-800 sm:px-6 lg:px-8">@svg('heroicon-s-check-circle', 'size-5 shrink-0 text-emerald-600', ['aria-hidden' => 'true']){{ session('status') }}</p>
        </div>
    @endif

    <main id="main" class="flex-1" tabindex="-1">
        {{ $slot }}
    </main>

    <footer class="relative isolate overflow-hidden border-t border-white/10 bg-[#071a2e] text-slate-300">
        <div aria-hidden="true" class="absolute -top-32 -right-24 -z-10 size-96 rounded-full bg-brand-600/20 blur-3xl"></div>
        <div aria-hidden="true" class="absolute bottom-0 -left-24 -z-10 size-80 rounded-full bg-sky-900/40 blur-3xl"></div>

        @unless ($isPreview)
            <div class="mx-auto max-w-7xl px-4 pt-12 sm:px-6 sm:pt-16 lg:px-8">
                @if (request()->routeIs('home'))
                    <div class="relative isolate overflow-hidden rounded-3xl border border-white/10 bg-gradient-to-br from-[#14395f] via-[#0e2a4a] to-[#0a2038] p-7 shadow-2xl shadow-black/30 sm:p-10">
                        <div aria-hidden="true" class="absolute -top-24 -right-16 -z-10 size-72 rounded-full bg-brand-600/30 blur-3xl"></div>
                        <div aria-hidden="true" class="absolute inset-0 -z-10 bg-[radial-gradient(circle_at_1px_1px,rgb(255_255_255/0.07)_1px,transparent_0)] [background-size:22px_22px] [mask-image:linear-gradient(to_left,black,transparent_70%)]"></div>
                        <div class="flex flex-col gap-6 lg:flex-row lg:items-center lg:justify-between">
                            <div class="max-w-2xl">
                                <p class="text-xs font-semibold uppercase tracking-[0.18em] text-brand-200">For suppliers</p>
                                <h2 class="mt-2 text-2xl font-bold tracking-tight text-white sm:text-3xl">Bring your showroom to business buyers</h2>
                                <p class="mt-2 text-sm leading-relaxed text-slate-300 sm:text-base">Show your products and capabilities. XPORTE screens suppliers and coordinates buyer inquiries.</p>
                            </div>
                            <a href="{{ route('storefront.become-supplier') }}" wire:navigate.hover class="inline-flex min-h-12 w-fit shrink-0 items-center justify-center gap-2.5 rounded-xl bg-white px-6 text-sm font-semibold text-slate-950 shadow-lg shadow-black/20 transition hover:-translate-y-0.5 hover:bg-slate-100 motion-reduce:transition-none motion-reduce:hover:translate-y-0">
                                Become a supplier
                                @svg('heroicon-o-arrow-right', 'size-4 shrink-0', ['aria-hidden' => 'true'])
                            </a>
                        </div>
                    </div>
                @endif
                @unless (request()->routeIs('home'))
                    <div class="flex flex-col gap-6 rounded-2xl border border-white/10 bg-white/5 p-6 sm:flex-row sm:items-center sm:justify-between sm:p-8">
                        <div class="max-w-2xl">
                            <h2 class="text-xl font-bold tracking-tight text-white sm:text-2xl">Ready to source your next collection?</h2>
                            <p class="mt-1.5 text-sm leading-relaxed text-slate-300 sm:text-base">Tell us what you need. One team coordinates suppliers, samples and your quotation.</p>
                        </div>
                        <div class="flex flex-wrap gap-3">
                            <a href="{{ route('storefront.quote') }}" data-quote-trigger class="inline-flex min-h-11 items-center justify-center gap-2 rounded-xl bg-brand-600 px-5 text-sm font-semibold text-white transition hover:bg-brand-500 motion-reduce:transition-none">
                                Get a quote
                                @svg('heroicon-o-arrow-up-right', 'size-4 shrink-0', ['aria-hidden' => 'true'])
                            </a>
                            <a href="{{ route('storefront.suppliers.index') }}" class="inline-flex min-h-11 items-center justify-center rounded-xl border border-white/25 px-5 text-sm font-semibold text-white transition hover:bg-white/10 motion-reduce:transition-none" wire:navigate>Explore showrooms</a>
                        </div>
                    </div>
                @endunless

                <ul class="grid gap-4 py-8 sm:grid-cols-3 sm:gap-6">
                    @foreach ([
                        ['heroicon-o-shield-check', 'Verified suppliers', 'Every showroom is reviewed before it goes live.'],
                        ['heroicon-o-chat-bubble-left-right', 'One team, one quotation', 'We coordinate suppliers so you deal with us only.'],
                        ['heroicon-o-beaker', 'Samples to production', 'Ready to ship, pre-order and custom manufacturing.'],
                    ] as [$icon, $title, $text])
                        <li class="flex items-start gap-3">
                            <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-brand-600/15 text-brand-200 ring-1 ring-brand-500/30">
                                @svg($icon, 'size-5', ['aria-hidden' => 'true'])
                            </span>
                            <div>
                                <p class="text-sm font-semibold text-white">{{ $title }}</p>
                                <p class="mt-0.5 text-sm leading-snug text-slate-400">{{ $text }}</p>
                            </div>
                        </li>
                    @endforeach
                </ul>

                <div class="grid gap-10 border-t border-white/10 py-10 lg:grid-cols-[1.25fr_repeat(4,minmax(0,1fr))] lg:gap-8">
                    <div class="max-w-sm">
                        <a href="{{ route('home') }}" class="inline-flex min-h-11 items-center" wire:navigate>
                            <img src="{{ asset('images/brand/xporte-logo-dark.png') }}" alt="{{ $siteName }}" width="660" height="174" class="h-11 w-auto shrink-0 object-contain">
                        </a>
                        <p class="mt-4 text-sm leading-relaxed text-slate-400">A curated B2B sourcing and manufacturing partner for fashion buyers. Discover verified showrooms, then let one team manage your quotation from request to offer.</p>
                        @if ($footerContact !== [])
                            <ul class="mt-5 grid gap-2.5 text-sm">
                                @foreach ($footerContact as [$icon, $text, $href])
                                    <li class="flex items-start gap-2.5">
                                        @svg($icon, 'mt-0.5 size-4 shrink-0 text-brand-200', ['aria-hidden' => 'true'])
                                        @if ($href)
                                            <a href="{{ $href }}" class="break-words text-slate-200 hover:text-white hover:underline">{{ $text }}</a>
                                        @else
                                            <span class="text-slate-300">{{ $text }}</span>
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                    <div class="grid grid-cols-2 gap-x-6 gap-y-8 sm:grid-cols-4 lg:contents">
                        @foreach ($footerLinks as $heading => $links)
                            <nav aria-labelledby="footer-{{ Str::slug($heading) }}" class="min-w-0">
                                <h2 id="footer-{{ Str::slug($heading) }}" class="text-xs font-bold tracking-[0.14em] text-brand-200 uppercase">{{ $heading }}</h2>
                                <ul class="mt-4 grid gap-1 text-sm">
                                    @foreach ($links as [$href, $label])
                                        <li><a href="{{ $href }}" class="inline-flex min-h-9 items-center text-slate-300 transition-colors hover:text-white motion-reduce:transition-none">{{ $label }}</a></li>
                                    @endforeach
                                </ul>
                            </nav>
                        @endforeach
                    </div>
                </div>
            </div>
        @endunless

        <div class="border-t border-white/10">
            <div class="mx-auto flex max-w-7xl flex-col gap-4 px-4 py-5 text-sm text-slate-400 sm:flex-row sm:items-center sm:justify-between sm:px-6 lg:px-8">
                <div class="flex flex-wrap items-center gap-x-5 gap-y-3">
                    <p>&copy; {{ now()->year }} {{ $siteName }}. All rights reserved.</p>
                    @unless ($isPreview)
                        <x-storefront.currency-switcher id="currency-footer" dark />
                    @endunless
                </div>
                <nav aria-label="Legal" class="flex flex-wrap items-center gap-x-5 gap-y-2">
                    <a href="{{ route('storefront.terms') }}" class="hover:text-white">Terms of use</a>
                    <a href="{{ route('storefront.privacy') }}" class="hover:text-white">Privacy policy</a>
                    @if ($user?->isCustomer())
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="cursor-pointer hover:text-white">Sign out</button>
                        </form>
                    @endif
                </nav>
            </div>
        </div>
    </footer>

    @unless ($isPreview)
        <nav aria-label="Mobile navigation" class="storefront-mobile-nav sm:hidden">
            <a href="{{ route('home') }}" @if (request()->routeIs('home')) aria-current="page" @endif wire:navigate>
                @svg('heroicon-o-home', 'size-5', ['aria-hidden' => 'true'])
                <span>Home</span>
            </a>
            <a href="{{ route('storefront.suppliers.index') }}" @if (request()->routeIs('storefront.suppliers.*')) aria-current="page" @endif class="storefront-mobile-showrooms" wire:navigate>
                @svg('heroicon-o-building-storefront', 'size-5', ['aria-hidden' => 'true'])
                <span>Showrooms</span>
            </a>
            <a href="{{ route('storefront.categories.index') }}" aria-label="Browse categories" @if (request()->routeIs('storefront.categories.*', 'storefront.products.*', 'storefront.offerings.show')) aria-current="page" @endif wire:navigate>
                @svg('heroicon-o-squares-2x2', 'size-5', ['aria-hidden' => 'true'])
                <span>Browse</span>
            </a>
            <a href="{{ route('storefront.quote') }}" data-quote-trigger @if (request()->routeIs('storefront.quote')) aria-current="page" @endif>
                @svg('heroicon-o-document-text', 'size-5', ['aria-hidden' => 'true'])
                <span>Quote</span>
            </a>
            @if ($hasWishlist)
                <a href="{{ route('storefront.wishlist') }}" @if (request()->routeIs('storefront.wishlist')) aria-current="page" @endif>
                    @svg('heroicon-o-heart', 'size-5', ['aria-hidden' => 'true'])
                    <span>Wishlist</span>
                </a>
            @endif
            <a href="{{ $accountHref }}" @if (request()->routeIs('account', 'login', 'register')) aria-current="page" @endif>
                @svg('heroicon-o-user', 'size-5', ['aria-hidden' => 'true'])
                <span>Account</span>
            </a>
        </nav>
        <dialog id="storefront-quote-dialog" aria-labelledby="storefront-quote-dialog-title" class="storefront-quote-dialog">
            <div class="storefront-quote-dialog-shell">
                <header class="flex items-start justify-between gap-4 border-b border-slate-200 px-5 py-4 sm:px-7 sm:py-5">
                    <div>
                        <h2 id="storefront-quote-dialog-title" tabindex="-1" class="text-xl font-semibold tracking-tight text-slate-950 sm:text-2xl">Get a quotation</h2>
                        <p class="mt-1 text-sm text-slate-600">One request, coordinated by the marketplace team.</p>
                    </div>
                    <button type="button" data-dialog-close class="grid size-11 shrink-0 place-items-center rounded-lg border border-slate-200 text-slate-700 hover:bg-slate-100" aria-label="Close quotation form">
                        @svg('heroicon-o-x-mark', 'size-5', ['aria-hidden' => 'true'])
                    </button>
                </header>
                <div id="storefront-quote-dialog-content" class="storefront-quote-dialog-content"></div>
            </div>
        </dialog>
        <div id="storefront-toasts" role="status" aria-live="polite" class="storefront-toasts"></div>
        {{-- Shown by ux-global.js once the page has scrolled down; hidden (and out of the tab order) until then. --}}
        <button type="button" class="ux-back-to-top" data-ux-back-to-top aria-label="Back to top">
            @svg('heroicon-o-arrow-up', 'size-5', ['aria-hidden' => 'true'])
        </button>
    @endunless
    @if ($usesLivewire)
    <script nonce="{{ Vite::cspNonce() }}" data-navigate-once>
        document.addEventListener('alpine:init', () => {
            Alpine.data('verificationCountdown', (seconds) => {
                let timer;

                return {
                    seconds,
                    init() {
                        if (this.seconds > 0) {
                            timer = setInterval(() => {
                                if (--this.seconds === 0) clearInterval(timer);
                            }, 1000);
                        }
                    },
                    destroy() {
                        clearInterval(timer);
                    },
                };
            });
        }, { once: true });
    </script>
    @livewireScripts
    @endif
</body>
</html>

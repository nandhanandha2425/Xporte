{{--
    The home banner: a looping showroom video behind the headline (a still image first, and instead of the video for
    visitors who prefer reduced motion, a data saver or a small screen), a glass search box, category shortcuts, floating
    cards that tilt with the pointer, and a stats bar with real counts. An admin-set home banner replaces the video.
    All of the motion is started by app.js and switched off for reduced-motion visitors.
--}}
@php
    $featured = $showrooms[0]['supplier'] ?? null;
    $featuredCover = $featured?->showroomImages[0] ?? ($showrooms[0]['cover'] ?? null);
    $heroStat = [
        ['showrooms', 'Verified showrooms', 'heroicon-o-building-storefront'],
        ['products', 'Products to source', 'heroicon-o-cube'],
        ['categories', 'Main categories', 'heroicon-o-squares-2x2'],
        ['collections', 'Collections', 'heroicon-o-sparkles'],
    ];
@endphp
<section aria-labelledby="home-heading" class="storefront-hero relative isolate overflow-hidden bg-[#071524] text-white" data-hero>
    <div class="storefront-hero-media absolute inset-0 -z-20" aria-hidden="true">
        <picture>
            @if ($banner && $banner['mobileImage'])
                <source media="(max-width: 639px)" srcset="{{ $banner['mobileImage'] }}">
            @endif
            <img
                src="{{ $banner['image'] ?? asset('images/storefront/showroom-hero.webp') }}"
                @unless ($banner) srcset="{{ asset('images/storefront/showroom-hero-800.webp') }} 800w, {{ asset('images/storefront/showroom-hero.webp') }} 1536w" sizes="100vw" @endunless
                alt=""
                width="1536"
                height="1024"
                fetchpriority="high"
                loading="eager"
                decoding="async"
                class="storefront-hero-layer h-full w-full object-cover object-[62%_center]"
            >
        </picture>
        @unless ($banner)
            <video data-hero-video data-src="{{ asset('videos/showroom-hero.mp4') }}" poster="{{ asset('images/storefront/showroom-hero.webp') }}" class="storefront-hero-layer storefront-hero-video absolute inset-0 h-full w-full object-cover object-[62%_center]" muted loop playsinline preload="none" tabindex="-1"></video>
        @endunless
    </div>
    <div aria-hidden="true" class="absolute inset-0 -z-10 bg-linear-to-r from-[#061322] via-[#061322]/85 to-[#061322]/10 sm:via-[#061322]/70"></div>
    <div aria-hidden="true" class="absolute inset-x-0 bottom-0 -z-10 h-2/5 bg-linear-to-t from-[#061322] to-transparent"></div>
    <div aria-hidden="true" class="storefront-hero-glow absolute -top-24 -left-24 -z-10 size-[26rem] rounded-full bg-brand-600/25 blur-3xl"></div>

    <div class="mx-auto grid max-w-7xl grid-cols-[minmax(0,1fr)] items-center gap-10 px-4 pt-12 pb-8 sm:px-6 sm:pt-16 lg:min-h-[38rem] lg:grid-cols-[minmax(0,1fr)_23rem] lg:gap-14 lg:px-8 lg:pt-20 xl:grid-cols-[minmax(0,1fr)_25rem]">
        <div class="max-w-[40rem]">
            <p class="storefront-hero-in inline-flex items-center gap-2.5 rounded-full border border-white/20 bg-white/10 py-1.5 pr-3.5 pl-2.5 text-[0.7rem] font-bold tracking-[0.16em] text-brand-100 uppercase backdrop-blur-md sm:text-xs">
                <span class="relative flex size-2">
                    <span class="storefront-hero-ping absolute inline-flex size-full rounded-full bg-brand-500 opacity-75"></span>
                    <span class="relative inline-flex size-2 rounded-full bg-brand-500"></span>
                </span>
                Virtual supplier showrooms
            </p>
            <h1 id="home-heading" @class(['storefront-hero-in mt-5 text-[clamp(2.65rem,7vw,5.3rem)] leading-[0.98] font-bold tracking-[-0.06em] [animation-delay:90ms]', 'max-w-[11ch]' => ! $banner, 'text-balance' => $banner])>
                @if ($banner)
                    {{ $banner['title'] }}
                @else
                    Step inside the <span class="bg-linear-to-r from-brand-100 via-brand-200 to-brand-500 bg-clip-text text-transparent">showroom.</span>
                @endif
            </h1>
            <p class="storefront-hero-in mt-5 max-w-md text-base leading-relaxed text-slate-100 [animation-delay:180ms] sm:text-lg">
                {{ $banner['subtitle'] ?? 'Meet the businesses behind the products. Tour verified showrooms, browse their collections, and send your bulk sourcing brief.' }}
            </p>

            <div class="storefront-hero-in mt-7 flex flex-wrap gap-2.5 [animation-delay:260ms] sm:mt-8 sm:gap-3">
                <a href="{{ $banner['href'] ?? '#showrooms' }}" class="storefront-cta group/cta inline-flex min-h-12 items-center gap-2 rounded-xl bg-brand-600 px-4 text-sm font-semibold text-white shadow-lg shadow-brand-700/30 transition hover:bg-brand-500 sm:px-6">
                    {{ $banner && $banner['href'] && $banner['label'] ? $banner['label'] : 'Explore showrooms' }}
                    @svg('heroicon-o-arrow-right', 'size-4 shrink-0 transition-transform group-hover/cta:translate-x-1', ['aria-hidden' => 'true'])
                </a>
                <a href="#inquiry" class="inline-flex min-h-12 items-center rounded-xl border border-white/40 bg-white/10 px-4 text-sm font-semibold text-white backdrop-blur-md transition hover:border-white hover:bg-white/20 sm:px-6">Send a bulk inquiry</a>
            </div>

            <form method="get" action="{{ route('storefront.suppliers.index') }}" role="search" aria-label="Showroom search" class="storefront-hero-in mt-7 flex max-w-md items-center rounded-2xl border border-white/25 bg-slate-950/55 p-1.5 shadow-2xl backdrop-blur-md transition focus-within:border-brand-500 focus-within:bg-slate-950/70 [animation-delay:340ms]">
                <label for="home-showroom-search" class="sr-only">Find a supplier showroom</label>
                @svg('heroicon-o-magnifying-glass', 'ml-2.5 size-5 shrink-0 text-slate-300', ['aria-hidden' => 'true'])
                <input id="home-showroom-search" name="q" placeholder="Find a supplier showroom" type="search" maxlength="120" class="min-h-11 min-w-0 flex-1 rounded-lg bg-transparent px-2.5 text-base text-white placeholder:text-slate-300 focus:outline-none sm:text-sm">
                <button type="submit" class="min-h-11 shrink-0 cursor-pointer rounded-xl bg-brand-600 px-4 text-sm font-semibold text-white transition hover:bg-brand-500 sm:px-5">Search</button>
            </form>

            @if ($categories->isNotEmpty())
                <ul aria-label="Popular categories" class="storefront-hero-in mt-4 flex max-w-xl flex-wrap gap-2 [animation-delay:420ms]">
                    @foreach ($categories->take(5) as $category)
                        <li>
                            <a href="{{ route('storefront.categories.show', ['slug' => $category->slug]) }}" class="inline-flex min-h-9 items-center rounded-full border border-white/25 bg-white/10 px-3.5 text-xs font-semibold text-white backdrop-blur-md transition hover:border-brand-200 hover:bg-white/20 hover:text-brand-100" wire:navigate.hover>{{ $category->name }}</a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>

        {{-- Floating cards: they bob gently and tilt toward the pointer, so the banner has depth. Wide screens only. --}}
        <div class="storefront-hero-stage relative hidden h-[35rem] lg:block" aria-label="Featured showroom">
            @if ($featured)
                <article class="storefront-hero-card storefront-float absolute inset-x-0 top-0 overflow-hidden rounded-3xl border border-white/25 bg-slate-950/55 shadow-2xl backdrop-blur-xl">
                    <div class="relative aspect-[16/10] overflow-hidden bg-slate-800">
                        @if ($featuredCover)
                            <img src="{{ $featuredCover }}" alt="" loading="eager" decoding="async" width="400" height="250" class="size-full object-cover">
                        @endif
                        <div aria-hidden="true" class="absolute inset-0 bg-linear-to-t from-slate-950/85 via-transparent to-transparent"></div>
                        <p class="absolute top-3 left-3 inline-flex items-center gap-1 rounded-full bg-white px-2.5 py-1 text-xs font-semibold text-slate-950">
                            @svg('heroicon-s-check-badge', 'size-4 text-brand-700', ['aria-hidden' => 'true'])
                            Featured showroom
                        </p>
                        @if ($featured->videoUrl || $featured->youtubeVideoId)
                            <button type="button" data-supplier-video="{{ $featured->youtubeVideoId }}" data-supplier-video-file="{{ $featured->videoUrl }}" data-video-title="{{ $featured->name }} showroom tour" aria-haspopup="dialog" class="absolute right-3 bottom-3 grid size-12 cursor-pointer place-items-center rounded-full bg-white text-slate-950 shadow-lg transition hover:scale-105 motion-reduce:transition-none">
                                @svg('heroicon-s-play', 'size-5 translate-x-px', ['aria-hidden' => 'true'])
                                <span class="sr-only">Play {{ $featured->name }} showroom tour</span>
                            </button>
                        @endif
                    </div>
                    <div class="p-4">
                        <h2 class="text-lg leading-tight font-bold break-words">{{ $featured->name }}</h2>
                        <p class="mt-1 flex flex-wrap items-center gap-x-2 text-sm text-slate-200">
                            @if ($featured->countryCode)
                                <span class="inline-flex items-center gap-1">@svg('heroicon-o-map-pin', 'size-4', ['aria-hidden' => 'true']){{ \App\Support\Storefront\Formats::country($featured->countryCode) }}</span>
                                <span aria-hidden="true">·</span>
                            @endif
                            {{ $featured->businessType?->getLabel() ?? 'Supplier' }}
                            <span aria-hidden="true">·</span>
                            {{ \App\Support\Storefront\Formats::number($featured->productCount) }} {{ \Illuminate\Support\Str::plural('product', $featured->productCount) }}
                        </p>
                        <a href="{{ route('storefront.suppliers.show', ['slug' => $featured->slug]) }}" class="mt-3.5 inline-flex min-h-10 w-full items-center justify-center gap-2 rounded-xl bg-white/15 text-sm font-semibold text-white transition hover:bg-white/25" wire:navigate.hover>
                            Enter showroom
                            @svg('heroicon-o-arrow-up-right', 'size-4', ['aria-hidden' => 'true'])
                        </a>
                    </div>
                </article>
            @endif

            <div class="storefront-hero-card storefront-hero-card-small storefront-float [animation-delay:-2.4s] absolute bottom-0 -left-12 w-64 rounded-2xl border border-white/25 bg-slate-950/65 p-3.5 shadow-2xl backdrop-blur-xl">
                <p class="text-xs font-bold tracking-[0.14em] text-brand-200 uppercase">Source your way</p>
                <ul class="mt-2.5 grid gap-1.5">
                    @foreach (\App\Enums\OfferingType::cases() as $type)
                        <li>
                            <a href="{{ route('storefront.offerings.show', ['offering' => $type->slug()]) }}" class="flex min-h-9 items-center justify-between gap-2 rounded-lg bg-white/10 px-3 text-sm font-medium text-white transition hover:bg-white/20" wire:navigate.hover>
                                {{ $type->getLabel() }}
                                @svg('heroicon-o-arrow-right', 'size-4 shrink-0 text-brand-200', ['aria-hidden' => 'true'])
                            </a>
                        </li>
                    @endforeach
                </ul>
            </div>
        </div>
    </div>

    <div class="mx-auto max-w-7xl px-4 pb-7 sm:px-6 lg:px-8">
        <dl class="grid grid-cols-2 gap-3 sm:grid-cols-4 sm:gap-4">
            @foreach ($heroStat as [$key, $label, $icon])
                <div data-showroom-tilt class="hstat storefront-hero-in storefront-room storefront-spot storefront-glow group relative overflow-hidden rounded-2xl border border-white/15 bg-gradient-to-br from-white/[0.12] to-white/[0.03] p-4 shadow-xl shadow-black/20 backdrop-blur-xl sm:p-5">
                    <div aria-hidden="true" class="hstat-sheen"></div>
                    <div class="relative flex items-center gap-3.5">
                        <span class="hstat-icon relative grid size-12 shrink-0 place-items-center rounded-2xl bg-gradient-to-br from-brand-500 to-brand-700 text-white shadow-lg shadow-brand-600/40">
                            <span aria-hidden="true" class="hstat-ring"></span>
                            @svg($icon, 'relative size-6', ['aria-hidden' => 'true'])
                        </span>
                        <div class="min-w-0">
                            <dd class="hstat-number text-3xl leading-none font-extrabold tracking-tight tabular-nums sm:text-4xl" data-count="{{ $heroStats[$key] }}">{{ \App\Support\Storefront\Formats::number((int) $heroStats[$key]) }}</dd>
                            <dt class="mt-1.5 text-xs font-medium text-slate-200 sm:text-sm">{{ $label }}</dt>
                        </div>
                    </div>
                    <div aria-hidden="true" class="hstat-bar mt-4"><span></span></div>
                </div>
            @endforeach
        </dl>
    </div>

    @unless ($banner)
        <button type="button" data-hero-toggle hidden aria-pressed="false" class="absolute top-4 right-4 z-10 inline-flex min-h-10 cursor-pointer items-center gap-2 rounded-full border border-white/25 bg-slate-950/50 px-3.5 text-xs font-semibold text-white backdrop-blur-md transition hover:bg-slate-950/70 sm:top-6 sm:right-6">
            @svg('heroicon-s-pause', 'size-4', ['aria-hidden' => 'true', 'data-icon-pause' => ''])
            @svg('heroicon-s-play', 'hidden size-4', ['aria-hidden' => 'true', 'data-icon-play' => ''])
            <span data-hero-toggle-label>Pause video</span>
        </button>
    @endunless
</section>

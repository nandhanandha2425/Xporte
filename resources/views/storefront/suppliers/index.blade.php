@php
    use App\Support\Storefront\Formats;

    $breadcrumbs = [['Home', route('home')], ['Suppliers', null]];
    $canonical = route('storefront.suppliers.index').($suppliers->currentPage() > 1 ? '?page='.$suppliers->currentPage() : '');
    $productSearch = $filters['q'] === '' ? [] : ['q' => $filters['q']];
    $spotlight = ! $isFiltered && $suppliers->onFirstPage() ? $suppliers->first() : null;
@endphp

<x-layouts::app title="Supplier showrooms">
    <x-slot:meta>
        <x-storefront.seo
            title="Supplier showrooms"
            description="Discover suppliers, view their showroom tours and products, and share your sourcing requirements with XPORTE."
            :canonical="$canonical"
            :breadcrumbs="$breadcrumbs"
            :indexable="! $isFiltered"
        />
    </x-slot:meta>

    <div class="border-b border-slate-200 bg-white">
        <div class="mx-auto max-w-7xl px-4 pt-5 sm:px-6 lg:px-8">
            <x-storefront.breadcrumbs :items="$breadcrumbs" />
        </div>
        @if ($spotlight)
            @php
                $featured = $spotlight['supplier'];
                $featuredCover = isset($featured->showroomImages[0]) ? ['url' => $featured->showroomImages[0]] : ($spotlight['summary']['cover'] ?? null);
            @endphp
        @endif
        <section class="relative isolate mt-5 overflow-hidden bg-slate-950 text-white">
            @if ($spotlight && $featuredCover)
                <img src="{{ $featuredCover['url'] }}" alt="" width="{{ $featuredCover['width'] ?? 1200 }}" height="{{ $featuredCover['height'] ?? 640 }}" fetchpriority="high" class="absolute inset-0 -z-20 h-full w-full object-cover object-center md:object-right">
            @endif
            <div aria-hidden="true" class="absolute inset-0 -z-10 bg-linear-to-r from-slate-950 via-slate-950/90 to-slate-950/45"></div>
            <div class="mx-auto flex min-h-64 max-w-7xl flex-col justify-center gap-7 px-4 py-10 sm:min-h-80 sm:px-6 lg:flex-row lg:items-end lg:justify-between lg:px-8">
                <div class="max-w-xl">
                    <h1 class="text-4xl font-bold tracking-tight sm:text-5xl">Supplier showrooms</h1>
                    <p class="mt-4 text-base leading-relaxed text-slate-200">Find manufacturing partners, see their collections and watch available showroom tours.</p>
                    <a href="#showroom-results" class="mt-6 inline-flex min-h-11 items-center gap-2 rounded-lg bg-white px-4 text-sm font-semibold text-slate-950 hover:bg-slate-100">
                        Browse suppliers
                        @svg('heroicon-o-arrow-down', 'size-4', ['aria-hidden' => 'true'])
                    </a>
                </div>
                @if ($spotlight)
                    <div class="flex max-w-md flex-col items-start gap-2 rounded-xl border border-white/30 bg-slate-950/70 p-4 lg:min-w-64">
                        <a href="{{ route('storefront.suppliers.show', ['slug' => $featured->slug]) }}" class="text-lg font-semibold text-white hover:underline">{{ $featured->name }}</a>
                        <p class="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-slate-200">
                            @if ($featured->isVerified)
                                <span class="inline-flex items-center gap-1">@svg('heroicon-s-check-badge', 'size-4 text-brand-200', ['aria-hidden' => 'true']) Verified supplier</span>
                            @endif
                            @if ($featured->countryCode)
                                <span>{{ Formats::country($featured->countryCode) }}</span>
                            @endif
                        </p>
                        <div class="mt-1 flex flex-wrap items-center gap-3">
                            <a href="{{ route('storefront.suppliers.show', ['slug' => $featured->slug]) }}" class="inline-flex min-h-11 items-center gap-2 text-sm font-semibold text-brand-200 hover:text-white">
                                Explore showroom
                                @svg('heroicon-o-arrow-up-right', 'size-4', ['aria-hidden' => 'true'])
                            </a>
                            @if ($featured->videoUrl !== null || $featured->youtubeVideoId !== null)
                                <button type="button" data-supplier-video="{{ $featured->youtubeVideoId }}" data-supplier-video-file="{{ $featured->videoUrl }}" data-video-title="{{ $featured->name }} showroom tour" aria-haspopup="dialog" class="inline-flex min-h-11 cursor-pointer items-center gap-2 rounded-md border border-white/40 px-3 text-sm font-semibold text-white hover:bg-white/15">
                                    @svg('heroicon-s-play', 'size-4', ['aria-hidden' => 'true'])
                                    Play tour
                                </button>
                            @endif
                        </div>
                    </div>
                @endif
            </div>
        </section>
    </div>

    <div id="showroom-results" class="mx-auto max-w-7xl scroll-mt-28 px-4 pb-14 sm:px-6 lg:px-8">
        <nav aria-label="Catalog views" class="mb-6 flex gap-6 border-b border-slate-200">
            <a href="{{ route('storefront.products.index', $productSearch) }}" class="inline-flex min-h-12 items-center border-b-2 border-transparent px-2 text-sm font-semibold text-slate-600 hover:border-slate-300 hover:text-slate-950">Products</a>
            <a href="{{ route('storefront.suppliers.index', $productSearch) }}" aria-current="page" class="inline-flex min-h-12 items-center border-b-2 border-brand-700 px-2 text-sm font-semibold text-brand-800">Suppliers</a>
        </nav>

        <div class="grid items-start gap-6 lg:grid-cols-[15rem_minmax(0,1fr)]">
            <aside class="rounded-xl border border-slate-200 bg-white shadow-sm" aria-label="Supplier filters">
                <details class="group lg:hidden" @if ($isFiltered) open @endif>
                    <summary class="flex min-h-12 cursor-pointer list-none items-center justify-between gap-2 px-4 text-sm font-semibold text-slate-950 [&::-webkit-details-marker]:hidden">
                        <span class="inline-flex items-center gap-2">
                            @svg('heroicon-o-adjustments-horizontal', 'size-5', ['aria-hidden' => 'true'])
                            Filters
                        </span>
                        @svg('heroicon-o-chevron-down', 'size-4 group-open:rotate-180', ['aria-hidden' => 'true'])
                    </summary>
                    <div class="border-t border-slate-200">
                        @include('storefront.suppliers.filters', ['filterPrefix' => 'mobile-'])
                    </div>
                </details>
                <div class="hidden lg:block">
                    @include('storefront.suppliers.filters', ['filterPrefix' => ''])
                </div>
            </aside>

            <section class="min-w-0" aria-labelledby="supplier-results-title">
                <div class="mb-4 flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
                    <h2 id="supplier-results-title" class="text-2xl font-bold tracking-tight text-slate-950">Explore showrooms</h2>
                    <p class="text-sm font-semibold text-slate-700">{{ Formats::number($suppliers->total()) }} {{ Str::plural('supplier', $suppliers->total()) }}</p>
                </div>

                @if ($suppliers->isEmpty())
                    <div class="grid min-h-60 place-items-center rounded-xl border border-slate-200 bg-white px-5 py-12 text-center">
                        <div class="max-w-sm">
                            <h3 class="text-lg font-bold tracking-tight text-slate-950">{{ $isFiltered ? 'No matching suppliers' : 'No suppliers yet' }}</h3>
                            <p class="mt-2 text-sm leading-6 text-slate-600">{{ $isFiltered ? 'Adjust your filters or tell us what you need.' : 'Suppliers appear here after approval. You can still send a sourcing request.' }}</p>
                            <a href="{{ route('home') }}#inquiry" class="mt-5 inline-flex min-h-11 items-center rounded-lg bg-brand-700 px-4 text-sm font-semibold text-white hover:bg-brand-800">Send an inquiry</a>
                        </div>
                    </div>
                @else
                    <ul class="grid gap-4 md:grid-cols-2 lg:grid-cols-1">
                        @foreach ($suppliers as $card)
                            <li>@include('storefront.suppliers.card', ['card' => $card])</li>
                        @endforeach
                    </ul>

                    @if ($suppliers->hasPages())
                        <div class="mt-8">{{ $suppliers->fragment('showroom-results')->links() }}</div>
                    @endif
                    @if ($suppliers->hasMorePages())
                        <div class="mt-5 text-center">
                            <a href="{{ $suppliers->nextPageUrl() }}" class="inline-flex min-h-11 items-center gap-2 rounded-lg border border-brand-700 px-4 text-sm font-semibold text-brand-800 hover:bg-brand-50">
                                More showrooms
                                @svg('heroicon-o-arrow-right', 'size-4', ['aria-hidden' => 'true'])
                            </a>
                        </div>
                    @endif
                @endif
            </section>
        </div>
    </div>

    <x-storefront.showroom-video-dialog />
</x-layouts::app>

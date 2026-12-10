@php
    /**
     * @var \Illuminate\Pagination\LengthAwarePaginator<int, array{supplier: \App\Domain\Catalog\PublicVendorData, cover: array{url: string, placeholder: ?string, width: ?int, height: ?int}|null}> $suppliers
     */
    $breadcrumbs = [['Home', route('home')], ['Suppliers', null]];
    $canonical = route('storefront.suppliers.index').($suppliers->currentPage() > 1 ? '?page='.$suppliers->currentPage() : '');
@endphp

<x-layouts::app title="Suppliers">
    <x-slot:meta>
        <x-storefront.seo
            title="Suppliers"
            description="Browse the suppliers on the marketplace. See their products, minimum orders and company videos, then request one quotation handled by our team."
            :canonical="$canonical"
            :breadcrumbs="$breadcrumbs"
        />
    </x-slot:meta>

    <div class="border-b border-slate-200 bg-white">
        <div class="mx-auto max-w-7xl px-4 py-6 sm:px-6 sm:py-8 lg:px-8">
            <x-storefront.breadcrumbs :items="$breadcrumbs" class="mb-4" />
            <h1 class="text-3xl font-bold tracking-tight text-slate-950 sm:text-4xl">Suppliers</h1>
            <p class="mt-2 max-w-3xl text-sm leading-6 text-slate-600 sm:text-base">
                Meet the businesses behind the products. Open a supplier to see everything they offer. Our team handles every quotation, so you never need to chase a supplier yourself.
            </p>
        </div>
    </div>

    <div class="mx-auto max-w-7xl px-4 py-6 sm:px-6 sm:py-8 lg:px-8">
        @if ($suppliers->isEmpty())
            <div class="grid min-h-60 place-items-center rounded-xl border border-slate-200 bg-white px-5 py-12 text-center">
                <div class="max-w-sm">
                    <h2 class="text-lg font-bold tracking-tight text-slate-950">No suppliers yet</h2>
                    <p class="mt-2 text-sm leading-6 text-slate-600">Suppliers appear here once our team approves them. You can still send a sourcing request.</p>
                    <a href="{{ route('storefront.quote') }}" data-quote-trigger class="mt-5 inline-flex min-h-11 items-center rounded-xl bg-brand-700 px-4 text-sm font-semibold text-white hover:bg-brand-800">Request a quote</a>
                </div>
            </div>
        @else
            <p class="mb-4 text-sm font-semibold text-slate-800">{{ \App\Support\Storefront\Formats::number($suppliers->total()) }} {{ Str::plural('supplier', $suppliers->total()) }}</p>
            <ul class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 lg:gap-5">
                @foreach ($suppliers as $card)
                    @php
                        $supplier = $card['supplier'];
                        $cover = $card['cover'];
                        $kind = $supplier->businessType?->getLabel() ?? 'Supplier';
                    @endphp
                    <li>
                        <article class="group relative flex h-full flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm transition hover:-translate-y-0.5 hover:border-slate-300 hover:shadow-md motion-reduce:transition-none motion-reduce:hover:translate-y-0">
                            <div class="relative aspect-[16/10] overflow-hidden bg-slate-200">
                                @if ($cover)
                                    @if ($cover['placeholder'])
                                        <img src="{{ $cover['placeholder'] }}" alt="" aria-hidden="true" class="absolute inset-0 h-full w-full object-cover blur-lg">
                                    @endif
                                    <img src="{{ $cover['url'] }}" alt="" loading="lazy" decoding="async" width="{{ $cover['width'] ?? 640 }}" height="{{ $cover['height'] ?? 400 }}" class="relative h-full w-full object-cover transition-transform duration-300 group-hover:scale-[1.03] motion-reduce:transition-none motion-reduce:group-hover:scale-100">
                                @else
                                    <div class="grid h-full place-items-center text-slate-400">
                                        @svg('heroicon-o-building-storefront', 'size-12', ['aria-hidden' => 'true'])
                                    </div>
                                @endif
                                {{-- The supplier's video plays here, muted and looping, while the card is on screen (see app.js). The
                                     photo shows until it starts, and for suppliers without a video. --}}
                                @if ($supplier->videoUrl !== null || $supplier->youtubeVideoId)
                                    {{-- An uploaded clip is played directly; the YouTube id is the fallback. --}}
                                    <div data-card-video="{{ $supplier->youtubeVideoId }}" data-card-video-file="{{ $supplier->videoUrl }}" aria-hidden="true" class="pointer-events-none absolute inset-0 overflow-hidden"></div>
                                @endif
                                <div aria-hidden="true" class="pointer-events-none absolute inset-x-0 bottom-0 h-2/3 bg-gradient-to-t from-slate-950/80 to-transparent"></div>

                                @if ($supplier->isVerified)
                                    <p class="absolute top-3 left-3 inline-flex items-center gap-1 rounded-full bg-white px-2.5 py-1 text-xs font-semibold text-emerald-800 shadow-sm">
                                        @svg('heroicon-s-check-badge', 'size-4', ['aria-hidden' => 'true'])
                                        Verified
                                    </p>
                                @endif

                                <div class="absolute inset-x-3 bottom-3 flex items-end gap-3 text-white">
                                    <div class="min-w-0 flex-1">
                                        <h2 class="text-base leading-snug font-semibold break-words sm:text-lg">
                                            <a href="{{ route('storefront.suppliers.show', ['slug' => $supplier->slug]) }}" class="after:absolute after:inset-0 focus-visible:outline-none focus-visible:after:outline-2 focus-visible:after:-outline-offset-2 focus-visible:after:outline-white" wire:navigate.hover>{{ $supplier->name }}</a>
                                        </h2>
                                        @if ($supplier->countryCode)
                                            <p class="mt-0.5 flex items-center gap-1.5 text-xs font-medium text-slate-100">
                                                <span aria-hidden="true">{{ \App\Support\Storefront\Formats::flag($supplier->countryCode) }}</span>
                                                {{ \App\Support\Storefront\Formats::country($supplier->countryCode) }}
                                            </p>
                                        @endif
                                    </div>
                                    @if ($supplier->videoUrl !== null || $supplier->youtubeVideoId)
                                        <button type="button" data-supplier-video="{{ $supplier->youtubeVideoId }}" data-supplier-video-file="{{ $supplier->videoUrl }}" data-video-title="{{ $supplier->name }} company video"
                                            class="relative z-10 grid size-11 shrink-0 cursor-pointer place-items-center rounded-full bg-white/95 text-slate-900 shadow-md ring-1 ring-slate-900/10 transition hover:bg-white motion-reduce:transition-none" aria-haspopup="dialog">
                                            @svg('heroicon-s-play', 'size-5 translate-x-px', ['aria-hidden' => 'true'])
                                            <span class="sr-only">Play {{ $supplier->name }} company video</span>
                                        </button>
                                    @endif
                                </div>
                            </div>

                            <div class="flex flex-1 flex-col gap-3 p-4">
                                <ul class="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm text-slate-700">
                                    <li class="font-medium">{{ $kind }}</li>
                                    @if ($supplier->yearsInBusiness !== null)
                                        <li class="flex items-center gap-2"><span aria-hidden="true" class="text-slate-400">·</span>{{ $supplier->yearsInBusiness }} {{ Str::plural('year', $supplier->yearsInBusiness) }} in business</li>
                                    @endif
                                    <li class="flex items-center gap-2"><span aria-hidden="true" class="text-slate-400">·</span>{{ \App\Support\Storefront\Formats::number($supplier->productCount) }} {{ Str::plural('product', $supplier->productCount) }}</li>
                                </ul>
                                @if ($supplier->description)
                                    <p class="line-clamp-2 text-sm leading-relaxed text-slate-600">{{ $supplier->description }}</p>
                                @endif
                                <span class="mt-auto inline-flex min-h-10 items-center justify-center gap-2 rounded-lg border border-slate-300 px-4 text-sm font-semibold text-slate-900 transition-colors group-hover:border-brand-700 group-hover:text-brand-800 motion-reduce:transition-none">
                                    View products
                                    @svg('heroicon-o-arrow-right', 'size-4 shrink-0', ['aria-hidden' => 'true'])
                                </span>
                            </div>
                        </article>
                    </li>
                @endforeach
            </ul>

            @if ($suppliers->hasPages())
                <div class="mt-8">{{ $suppliers->links() }}</div>
            @endif
        @endif
    </div>

    {{-- The video loads only when a play button is pressed, so listing suppliers sends nothing to YouTube. --}}
    <dialog id="supplier-video-dialog" aria-labelledby="supplier-video-title" class="m-auto w-[min(56rem,calc(100%-1.5rem))] max-w-none overflow-hidden rounded-2xl border-0 bg-slate-950 p-0 text-white shadow-2xl backdrop:bg-slate-950/70">
        <div class="flex items-center justify-between gap-3 px-4 py-2.5">
            <h2 id="supplier-video-title" class="min-w-0 truncate text-sm font-semibold">Company video</h2>
            <button type="button" data-dialog-close aria-label="Close video" class="grid size-11 shrink-0 cursor-pointer place-items-center rounded-lg text-white hover:bg-white/10">
                @svg('heroicon-o-x-mark', 'size-5', ['aria-hidden' => 'true'])
            </button>
        </div>
        <iframe id="supplier-video-frame" title="Company video" class="aspect-video w-full bg-black" referrerpolicy="strict-origin-when-cross-origin" allow="fullscreen" allowfullscreen></iframe>
        <video id="supplier-video-file" class="aspect-video w-full bg-black" controls playsinline hidden></video>
    </dialog>
</x-layouts::app>

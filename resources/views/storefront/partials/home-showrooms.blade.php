<section id="showrooms" aria-labelledby="showrooms-heading" class="mx-auto max-w-7xl scroll-mt-6 px-4 py-12 sm:px-6 sm:py-16 lg:px-8" data-showroom-carousel>
    <div class="flex flex-wrap items-end justify-between gap-x-6 gap-y-3">
        <div>
            <h2 id="showrooms-heading" class="text-3xl font-bold tracking-[-0.04em] text-slate-950 sm:text-4xl">Verified virtual showrooms</h2>
            <p class="mt-2 max-w-2xl text-sm leading-relaxed text-slate-600 sm:text-base">Get to know the suppliers behind the products and watch tours where available.</p>
        </div>
        <div class="flex items-center gap-3">
            <a href="{{ route('storefront.suppliers.index') }}" class="inline-flex min-h-11 items-center gap-2 rounded-md text-sm font-semibold text-brand-700 hover:underline">
                View all showrooms
                @svg('heroicon-o-arrow-right', 'size-4', ['aria-hidden' => 'true'])
            </a>
            @if (count($showrooms) > 1)
                <div class="flex items-center gap-1.5">
                    <button type="button" aria-label="Previous showrooms" aria-controls="home-showroom-track" data-showroom-prev disabled class="grid size-11 cursor-pointer place-items-center rounded-full border border-slate-300 bg-white text-slate-900 hover:border-brand-700 hover:text-brand-800 disabled:cursor-default disabled:opacity-50">
                        @svg('heroicon-o-chevron-left', 'size-4', ['aria-hidden' => 'true'])
                    </button>
                    <button type="button" aria-label="Next showrooms" aria-controls="home-showroom-track" data-showroom-next class="grid size-11 cursor-pointer place-items-center rounded-full border border-slate-300 bg-white text-slate-900 hover:border-brand-700 hover:text-brand-800 disabled:cursor-default disabled:opacity-50">
                        @svg('heroicon-o-chevron-right', 'size-4', ['aria-hidden' => 'true'])
                    </button>
                </div>
            @endif
        </div>
    </div>
    @if ($showrooms === [])
        <div class="mt-5 flex flex-wrap items-center justify-between gap-5 rounded-2xl border border-slate-200 bg-white p-6 sm:p-8">
            <div>
                <h3 class="text-lg font-semibold text-slate-950">Showrooms open after verification</h3>
                <p class="mt-1 text-sm leading-relaxed text-slate-600">Browse the supplier directory or tell us what you need to source.</p>
            </div>
            <a href="#inquiry" class="inline-flex min-h-11 items-center rounded-lg bg-brand-700 px-4 text-sm font-semibold text-white hover:bg-brand-800">Send an inquiry</a>
        </div>
    @else
        <ul id="home-showroom-track" data-showroom-track data-reveal class="mt-5 grid auto-cols-[84%] grid-flow-col snap-x snap-mandatory gap-4 overflow-x-auto p-1 pb-3 sm:auto-cols-[47%] sm:gap-5 lg:auto-cols-[calc((100%_-_2.5rem)_/_3)]">
            @foreach ($showrooms as $showroom)
                @php
                    $supplier = $showroom['supplier'];
                    $cover = $supplier->showroomImages[0] ?? $showroom['cover'];
                @endphp
                <li class="storefront-reveal min-w-0 snap-start scroll-ms-1">
                    <article data-showroom-tilt class="group/room storefront-room flex h-full flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm transition-shadow duration-300 hover:shadow-2xl hover:shadow-slate-900/15 motion-reduce:transition-none">
                        <div class="relative isolate aspect-[16/10] overflow-hidden bg-linear-to-br from-slate-950 via-[#134069] to-brand-700">
                            @if ($cover)
                                <img src="{{ $cover }}" alt="" loading="{{ $loop->index < 3 ? 'eager' : 'lazy' }}" decoding="async" width="640" height="400" class="h-full w-full object-cover transition duration-700 ease-out group-hover/room:scale-105 motion-reduce:transition-none motion-reduce:group-hover/room:scale-100">
                            @else
                                <div class="grid h-full place-items-center text-brand-200/80">
                                    @svg('heroicon-o-building-storefront', 'size-16', ['aria-hidden' => 'true'])
                                </div>
                            @endif
                            @if ($supplier->videoUrl || $supplier->youtubeVideoId)
                                {{-- Plays muted while the card is on screen (initCardVideos in app.js); the photo shows until it loads. --}}
                                <div data-card-video="{{ $supplier->youtubeVideoId }}" data-card-video-file="{{ $supplier->videoUrl }}" aria-hidden="true" class="pointer-events-none absolute inset-0 overflow-hidden"></div>
                                <span class="absolute top-3 right-3 inline-flex items-center gap-1.5 rounded-full bg-slate-950/55 px-2.5 py-1 text-xs font-semibold tracking-wide text-white uppercase backdrop-blur-md">
                                    <span aria-hidden="true" class="storefront-live-dot size-2 rounded-full bg-brand-500"></span>
                                    Live tour
                                </span>
                            @endif
                            <div aria-hidden="true" class="pointer-events-none absolute inset-x-0 bottom-0 h-2/3 bg-linear-to-t from-slate-950 to-transparent"></div>
                            <span class="absolute top-3 left-3 inline-flex items-center gap-1.5 rounded-full bg-white px-2.5 py-1 text-xs font-semibold text-slate-950 shadow-sm">
                                @svg('heroicon-s-check-badge', 'size-4 text-brand-700', ['aria-hidden' => 'true'])
                                Verified supplier
                            </span>
                            <div class="absolute inset-x-4 bottom-4 flex items-end justify-between gap-3 text-white">
                                <div class="min-w-0">
                                    <h3 class="text-lg font-bold leading-tight break-words sm:text-xl">{{ $supplier->name }}</h3>
                                    @if ($supplier->countryCode)
                                        <p class="mt-1.5 flex items-center gap-1 text-sm text-slate-100">
                                            @svg('heroicon-o-map-pin', 'size-4 shrink-0', ['aria-hidden' => 'true'])
                                            {{ \App\Support\Storefront\Formats::country($supplier->countryCode) }}
                                        </p>
                                    @endif
                                </div>
                                @if ($supplier->videoUrl || $supplier->youtubeVideoId)
                                    <button type="button" data-supplier-video="{{ $supplier->youtubeVideoId }}" data-supplier-video-file="{{ $supplier->videoUrl }}" data-video-title="{{ $supplier->name }} showroom tour" aria-haspopup="dialog"
                                        class="storefront-play relative z-10 grid size-11 shrink-0 cursor-pointer place-items-center rounded-full bg-white text-slate-950 shadow-sm transition hover:scale-110 hover:bg-brand-100 motion-reduce:transition-none motion-reduce:hover:scale-100">
                                        @svg('heroicon-s-play', 'size-5 translate-x-px', ['aria-hidden' => 'true'])
                                        <span class="sr-only">Play {{ $supplier->name }} showroom tour</span>
                                    </button>
                                @endif
                            </div>
                        </div>
                        <div class="flex flex-1 flex-wrap items-center justify-between gap-x-3 gap-y-2 p-3.5 sm:p-4">
                            <p class="text-sm text-slate-600">{{ $supplier->businessType?->getLabel() ?? 'Supplier' }} <span aria-hidden="true">·</span> {{ \App\Support\Storefront\Formats::number($supplier->productCount) }} {{ Str::plural('product', $supplier->productCount) }}</p>
                            <a href="{{ route('storefront.suppliers.show', ['slug' => $supplier->slug]) }}" aria-label="Explore {{ $supplier->name }} showroom" class="group/explore inline-flex min-h-11 items-center gap-1.5 rounded-lg border border-brand-700 px-3 text-sm font-semibold text-brand-800 hover:bg-brand-50">
                                Explore
                                @svg('heroicon-o-arrow-up-right', 'size-4 transition-transform group-hover/explore:translate-x-0.5 group-hover/explore:-translate-y-0.5', ['aria-hidden' => 'true'])
                            </a>
                        </div>
                    </article>
                </li>
            @endforeach
        </ul>
        <x-storefront.showroom-video-dialog />
    @endif
</section>

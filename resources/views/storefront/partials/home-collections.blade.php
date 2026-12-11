@php
    // Order matters: it is the order of the cards. The last value is the accent each card glows with.
    $offeringOptions = [
        [\App\Enums\OfferingType::ReadyToShip, 'Ready to ship', 'Available products for faster dispatch.', 'heroicon-o-cube', ['In stock', 'Faster dispatch']],
        [\App\Enums\OfferingType::PreOrder, 'Pre-order collections', 'Plan ahead and reserve a future production run.', 'heroicon-o-calendar-days', ['Future runs', 'Reserve early']],
        [\App\Enums\OfferingType::WhiteLabeling, 'Custom manufacturing', 'Source products made or packaged for your brand.', 'heroicon-o-tag', ['Your brand', 'Made to spec']],
    ];
@endphp
{{--
    "Shop by sourcing type": a dark band with drifting glow, three tilting cards (pointer spotlight, travelling edge light,
    zooming cover, thumbnails that rise on hover). Phones and tablets swipe through one row. All motion is CSS or the shared
    tilt script in app.js and is switched off for reduced motion.
--}}
<section id="collections" aria-labelledby="offerings-heading" class="relative isolate scroll-mt-6 overflow-hidden bg-[#050d18] text-white">
    <div aria-hidden="true" class="pointer-events-none absolute inset-0 -z-10">
        <div class="storefront-orb absolute -top-24 -left-24 size-96 rounded-full bg-brand-600/30 blur-3xl"></div>
        <div class="storefront-orb storefront-orb-b absolute -right-32 bottom-0 size-[28rem] rounded-full bg-sky-500/20 blur-3xl"></div>
        <div class="absolute inset-0 bg-[radial-gradient(circle_at_1px_1px,rgb(255_255_255/0.07)_1px,transparent_0)] bg-[size:28px_28px] mask-[radial-gradient(ellipse_at_center,black,transparent_75%)]"></div>
    </div>

    <div class="mx-auto max-w-7xl px-4 py-14 sm:px-6 sm:py-20 lg:px-8">
        <div data-reveal class="flex flex-wrap items-end justify-between gap-x-6 gap-y-4">
            <div class="storefront-reveal">
                <p class="text-xs font-bold tracking-[0.18em] text-brand-500 uppercase">Three ways to source</p>
                <h2 id="offerings-heading" class="mt-2 text-3xl font-bold tracking-[-0.04em] sm:text-5xl">Shop by sourcing type</h2>
                <p class="mt-3 max-w-2xl text-sm leading-relaxed text-slate-300 sm:text-base">Browse collections for your stock needs, next season, or own label.</p>
            </div>
            <a href="{{ route('storefront.products.index') }}" class="storefront-reveal group/all inline-flex min-h-11 items-center gap-2 rounded-full border border-white/25 bg-white/5 px-5 text-sm font-semibold text-white backdrop-blur transition hover:border-brand-500 hover:bg-white/10">
                View all collections
                @svg('heroicon-o-arrow-right', 'size-4 transition-transform group-hover/all:translate-x-1', ['aria-hidden' => 'true'])
            </a>
        </div>

        <ul data-reveal class="-mx-4 mt-8 flex scroll-px-4 snap-x snap-mandatory gap-4 overflow-x-auto px-4 pb-3 [scrollbar-width:none] sm:-mx-6 sm:scroll-px-6 sm:px-6 lg:mx-0 lg:mt-10 lg:grid lg:snap-none lg:grid-cols-3 lg:gap-6 lg:overflow-visible lg:px-0 lg:pb-0 [&::-webkit-scrollbar]:hidden">
            @foreach ($offeringOptions as $index => [$type, $title, $description, $icon, $chips])
                @php
                    $collection = $collections[$type->value];
                    // Photography first (shared with Browse categories); a product photo if the file is ever missing.
                    $art = 'images/storefront/categories/'.['apparel', 'knitwear', 'leather-garments'][$index].'.webp';
                    $cover = file_exists(public_path($art)) ? asset($art)
                        : (collect($collection)->first(fn (array $product): bool => filled($product['image']))['image'] ?? null);
                    $link = route('storefront.offerings.show', ['offering' => $type->slug()]);
                @endphp
                <li class="storefront-reveal w-[86%] shrink-0 snap-start sm:w-[58%] lg:w-auto lg:min-w-0">
                    <div data-showroom-tilt class="storefront-room storefront-spot storefront-glow group/card relative flex h-full flex-col overflow-hidden rounded-3xl border border-white/10 bg-white/[0.06] shadow-2xl shadow-black/40 backdrop-blur-sm">
                        <a href="{{ $link }}" aria-label="{{ $title }}: browse the collection" class="relative isolate flex min-h-60 items-end justify-between gap-3 p-5 text-white focus-visible:outline-2 focus-visible:-outline-offset-4 focus-visible:outline-white sm:min-h-64">
                            @if ($cover)
                                <img src="{{ $cover }}" alt="" loading="lazy" decoding="async" width="1200" height="800" class="absolute inset-0 -z-20 h-full w-full object-cover transition duration-[1200ms] ease-out group-hover/card:scale-110 motion-reduce:transition-none motion-reduce:group-hover/card:scale-100">
                            @endif
                            <span aria-hidden="true" class="absolute inset-0 -z-10 bg-linear-to-t from-[#050d18] via-[#050d18]/65 to-[#050d18]/10"></span>

                            <span class="absolute top-5 left-5 grid size-11 place-items-center rounded-xl border border-white/25 bg-white/10 backdrop-blur-md">
                                <span aria-hidden="true" class="storefront-icon-ring absolute inset-0 rounded-xl border border-brand-500/70"></span>
                                @svg($icon, 'size-5', ['aria-hidden' => 'true'])
                            </span>
                            <span aria-hidden="true" class="absolute top-4 right-5 text-5xl font-black tracking-tighter text-white/15 transition duration-500 group-hover/card:text-white/35">0{{ $index + 1 }}</span>

                            <span class="min-w-0">
                                <span class="flex flex-wrap gap-1.5">
                                    @foreach ($chips as $chip)
                                        <span class="rounded-full border border-white/20 bg-white/10 px-2.5 py-0.5 text-[0.7rem] font-semibold tracking-wide text-white/90 uppercase backdrop-blur">{{ $chip }}</span>
                                    @endforeach
                                </span>
                                <span class="mt-3 block text-2xl font-bold leading-tight tracking-tight sm:text-[1.7rem]">{{ $title }}</span>
                                <span class="mt-1.5 block max-w-xs text-sm leading-snug text-slate-200">{{ $description }}</span>
                            </span>
                            <span class="grid size-11 shrink-0 place-items-center rounded-full border border-white/50 bg-white/10 backdrop-blur-md transition duration-300 group-hover/card:rotate-45 group-hover/card:border-brand-500 group-hover/card:bg-brand-600 motion-reduce:transition-none motion-reduce:group-hover/card:rotate-0">
                                @svg('heroicon-o-arrow-up-right', 'size-5', ['aria-hidden' => 'true'])
                            </span>
                        </a>

                        @if ($collection !== [])
                            <ul class="grid grid-cols-3 gap-2.5 p-3.5">
                                @foreach ($collection as $item)
                                    <li class="min-w-0">
                                        <a href="{{ route('storefront.products.show', ['slug' => $item['slug'], 'offering' => $type->value]) }}" class="group/item block rounded-xl border border-white/10 bg-white/[0.07] p-1.5 transition duration-300 hover:-translate-y-1.5 hover:border-brand-500/60 hover:bg-white/[0.14] hover:shadow-lg hover:shadow-black/40 focus-visible:outline-2 focus-visible:outline-brand-500 motion-reduce:transition-none motion-reduce:hover:translate-y-0">
                                            <span class="block aspect-[4/3] overflow-hidden rounded-lg bg-slate-200">
                                                @if ($item['image'])
                                                    <img src="{{ $item['image'] }}" alt="" loading="lazy" decoding="async" width="240" height="180" class="h-full w-full object-cover transition duration-500 group-hover/item:scale-110 motion-reduce:transition-none motion-reduce:group-hover/item:scale-100">
                                                @else
                                                    <span class="grid h-full place-items-center text-slate-500">
                                                        @svg('heroicon-o-cube', 'size-5', ['aria-hidden' => 'true'])
                                                    </span>
                                                @endif
                                            </span>
                                            <span class="mt-1.5 line-clamp-2 min-h-8 text-xs leading-snug font-semibold text-slate-100">{{ $item['name'] }}</span>
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                            <a href="{{ $link }}" class="group/more mt-auto mx-3.5 mb-3.5 inline-flex min-h-11 items-center justify-center gap-2 rounded-xl border border-white/15 bg-white/5 text-sm font-semibold text-white transition hover:border-brand-500 hover:bg-brand-600/90">
                                Explore {{ \Illuminate\Support\Str::lower($title) }}
                                @svg('heroicon-o-arrow-right', 'size-4 transition-transform group-hover/more:translate-x-1', ['aria-hidden' => 'true'])
                            </a>
                        @else
                            <p class="p-5 text-sm text-slate-300">No published products in this collection yet.</p>
                        @endif
                    </div>
                </li>
            @endforeach
        </ul>
    </div>
</section>

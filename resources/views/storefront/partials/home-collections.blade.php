@php
    $offeringOptions = [
        [\App\Enums\OfferingType::ReadyToShip, 'Ready to ship', 'Available products for faster dispatch.', 'heroicon-o-cube', 'from-[#0f4160] to-[#071728]'],
        [\App\Enums\OfferingType::PreOrder, 'Pre-order collections', 'Plan ahead and reserve a future production run.', 'heroicon-o-calendar-days', 'from-[#373e72] to-[#1a2546]'],
        [\App\Enums\OfferingType::WhiteLabeling, 'Private label manufacturing', 'Source products made or packaged for your brand.', 'heroicon-o-tag', 'from-[#26554f] to-[#122f33]'],
    ];
@endphp
<section id="collections" aria-labelledby="offerings-heading" class="scroll-mt-6 bg-[#edf2f6]">
    <div class="mx-auto max-w-7xl px-4 py-12 sm:px-6 sm:py-16 lg:px-8">
        <div class="flex flex-wrap items-end justify-between gap-x-6 gap-y-3">
            <div>
                <h2 id="offerings-heading" class="text-3xl font-bold tracking-[-0.04em] text-slate-950 sm:text-4xl">Shop by sourcing type</h2>
                <p class="mt-2 max-w-2xl text-sm leading-relaxed text-slate-600 sm:text-base">Browse collections for your stock needs, next season, or own label.</p>
            </div>
            <a href="{{ route('storefront.products.index') }}" class="inline-flex min-h-11 items-center gap-2 rounded-md text-sm font-semibold text-brand-700 hover:underline">
                View all collections
                @svg('heroicon-o-arrow-right', 'size-4', ['aria-hidden' => 'true'])
            </a>
        </div>
        <ul class="mt-5 grid gap-4 lg:grid-cols-3">
            @foreach ($offeringOptions as [$type, $title, $description, $icon, $gradient])
                @php
                    $collection = $collections[$type->value];
                    $cover = collect($collection)->first(fn (array $product): bool => filled($product['image']))['image'] ?? null;
                    $link = route('storefront.offerings.show', ['offering' => $type->slug()]);
                @endphp
                <li class="min-w-0 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                    <a href="{{ $link }}" class="relative isolate flex min-h-44 items-end justify-between gap-3 bg-linear-to-br p-5 text-white hover:underline focus-visible:outline-2 focus-visible:-outline-offset-4 focus-visible:outline-white {{ $gradient }}">
                        @if ($cover)
                            <img src="{{ $cover }}" alt="" loading="lazy" decoding="async" width="640" height="400" class="absolute inset-0 -z-20 h-full w-full object-cover">
                            <span aria-hidden="true" class="absolute inset-0 -z-10 bg-linear-to-t from-slate-950 via-slate-950/70 to-slate-950/20"></span>
                        @endif
                        <span>
                            <span class="mb-3 inline-grid size-9 place-items-center rounded-lg bg-white/15">
                                @svg($icon, 'size-5', ['aria-hidden' => 'true'])
                            </span>
                            <span class="block text-lg font-bold leading-tight sm:text-xl">{{ $title }}</span>
                            <span class="mt-1.5 block text-sm leading-snug text-slate-100">{{ $description }}</span>
                        </span>
                        <span class="grid size-9 shrink-0 place-items-center rounded-full border border-white/70">
                            @svg('heroicon-o-arrow-up-right', 'size-4', ['aria-hidden' => 'true'])
                        </span>
                    </a>
                    @if ($collection !== [])
                        <ul class="grid grid-cols-3 gap-2 p-3">
                            @foreach ($collection as $item)
                                <li class="min-w-0">
                                    <a href="{{ route('storefront.products.show', ['slug' => $item['slug'], 'offering' => $type->value]) }}" class="group block rounded-lg bg-slate-50 p-1.5">
                                        <span class="block aspect-[4/3] overflow-hidden rounded-md bg-slate-200">
                                            @if ($item['image'])
                                                <img src="{{ $item['image'] }}" alt="" loading="lazy" decoding="async" width="240" height="180" class="h-full w-full object-cover">
                                            @else
                                                <span class="grid h-full place-items-center text-slate-500">
                                                    @svg('heroicon-o-cube', 'size-5', ['aria-hidden' => 'true'])
                                                </span>
                                            @endif
                                        </span>
                                        <span class="mt-1.5 line-clamp-2 min-h-8 text-xs leading-snug font-semibold text-slate-800 group-hover:underline">{{ $item['name'] }}</span>
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    @else
                        <p class="p-4 text-sm text-slate-600">No published products in this collection yet.</p>
                    @endif
                </li>
            @endforeach
        </ul>
    </div>
</section>

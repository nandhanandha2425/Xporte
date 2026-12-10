@props(['product', 'offering' => null, 'showPrices' => true, 'prioritizeImage' => false])
@php
    // With an offering, the card shows that offering's terms. Without one, it summarises the product: every offering
    // type (in the same order as the navigation), the full price range and the lowest minimum order.
    $image = $product->images[0] ?? null;
    $alternateImage = $product->images[1] ?? null;
    $offeringTypes = $offering !== null
        ? [$offering->type]
        : array_values(array_filter(\App\Enums\OfferingType::cases(), fn ($type) => in_array($type, $product->offeringTypes, true)));
    $price = $showPrices
        ? \App\Support\Storefront\Formats::priceRange(
            $offering === null ? $product->priceMin : $offering->priceMin,
            $offering === null ? $product->priceMax : $offering->priceMax,
        )
        : null;
    $minimum = $offering?->moq ?? $product->minMoq;
    $minimumLabel = $offering === null && count($product->offeringTypes) > 1 ? 'Min. order from' : 'Min. order';
    $href = route('storefront.products.show', array_filter(['slug' => $product->slug, 'offering' => $offering?->type->value]));
    $quoteHref = route('storefront.quote', array_filter(['product' => $product->slug, 'offering' => $offering?->type->value]));
    $viewer = auth()->user();
    $heart = $viewer === null || $viewer->isCustomer();
@endphp
{{--
    A product card: a framed portrait photo (hover zoom and a second photo on pointer devices), sourcing options as
    small chips, the supplier, price and minimum order. The title link covers the whole card; "Get quote" sits above it
    and opens the quotation dialog. Motion lives in ux-products.css and is off for reduced motion.
--}}
<article data-product-card class="product-card @container relative flex h-full min-w-0 flex-col rounded-[1.25rem] border border-slate-200/80 bg-white p-2">
    <div class="product-card-media relative aspect-[4/5] overflow-hidden rounded-[0.95rem] bg-[#f1eee9]">
        @if ($image)
            @if ($image['placeholder'])
                <img src="{{ $image['placeholder'] }}" alt="" aria-hidden="true" class="absolute inset-0 h-full w-full object-cover blur-lg">
            @endif
            <img src="{{ $image['url'] }}" alt="" loading="{{ $prioritizeImage ? 'eager' : 'lazy' }}" @if ($prioritizeImage) fetchpriority="high" @endif decoding="async" width="{{ $image['width'] ?? 640 }}" height="{{ $image['height'] ?? 480 }}" @if ($image['placeholder']) data-product-blur-up @endif class="product-card-photo relative h-full w-full object-cover">
            @if ($alternateImage && $alternateImage['url'] !== $image['url'])
                <template data-product-alternate>
                    <img src="{{ $alternateImage['url'] }}" alt="" aria-hidden="true" decoding="async" class="product-card-alternate pointer-events-none absolute inset-0 size-full object-cover">
                </template>
            @endif
        @else
            <div class="grid h-full place-items-center text-slate-400">
                @svg('heroicon-o-photo', 'size-9', ['aria-hidden' => 'true'])
            </div>
        @endif
        <span aria-hidden="true" class="product-card-scrim pointer-events-none absolute inset-0"></span>
        @if ($heart)
            <x-storefront.wishlist-button :slug="$product->slug" :name="$product->name" class="absolute top-1.5 right-1.5 z-10 @[15rem]:top-2 @[15rem]:right-2" />
        @endif
        <a href="{{ $quoteHref }}" data-quote-trigger class="product-card-quote absolute right-2 bottom-2 z-10 inline-flex min-h-9 items-center gap-1.5 rounded-full bg-slate-950/90 px-3 text-[0.6875rem] font-semibold text-white shadow-lg ring-1 ring-white/10 backdrop-blur-sm before:absolute before:-inset-1 hover:bg-brand-700 focus-visible:bg-brand-700 @[15rem]:right-2.5 @[15rem]:bottom-2.5 @[15rem]:min-h-11 @[15rem]:px-4 @[15rem]:text-xs">
            Get quote<span class="sr-only"> for {{ $product->name }}</span>
            @svg('heroicon-m-arrow-up-right', 'product-card-quote-icon size-3.5', ['aria-hidden' => 'true'])
        </a>
    </div>
    @if ($offeringTypes !== [])
        {{-- Over the photo on roomy cards; under it, in a row, on narrow ones (two-column phone grids). --}}
        <ul aria-label="Sourcing options" @class(['product-card-chips flex flex-wrap gap-1 px-1.5 pt-2.5 @[15rem]:absolute @[15rem]:top-[1.125rem] @[15rem]:left-[1.125rem] @[15rem]:flex-col @[15rem]:items-start @[15rem]:p-0', '@[15rem]:right-[4.25rem]' => $heart, '@[15rem]:right-[1.125rem]' => ! $heart])>
            @foreach ($offeringTypes as $type)
                <li class="product-card-chip product-card-chip-{{ $type->value }} inline-flex max-w-full items-center gap-1.5 rounded-md bg-slate-100 px-1.5 py-1 text-[0.6875rem] leading-tight font-semibold text-slate-800 @[15rem]:rounded-full @[15rem]:pr-2 @[15rem]:leading-none @[15rem]:tracking-[0.01em] @[15rem]:bg-white/90 @[15rem]:text-slate-900 @[15rem]:ring-1 @[15rem]:ring-slate-900/5 @[15rem]:backdrop-blur-sm">
                    <span aria-hidden="true" class="product-card-chip-dot hidden size-1.5 shrink-0 rounded-full @[15rem]:block"></span>
                    <span class="min-w-0 @[15rem]:truncate">{{ $type->getLabel() }}</span>
                </li>
            @endforeach
        </ul>
    @endif
    <div class="flex flex-1 flex-col gap-2 px-1.5 pt-2.5 pb-1.5 @[15rem]:px-2 @[15rem]:pt-3.5">
        <h3 class="min-w-0 text-sm leading-snug font-semibold tracking-[-0.01em] text-slate-950 @[15rem]:text-[0.95rem]">
            <a href="{{ $href }}" class="line-clamp-2 after:absolute after:inset-0 after:rounded-[1.25rem] focus-visible:outline-none focus-visible:after:shadow-[inset_0_0_0_4px_white] focus-visible:after:outline-2 focus-visible:after:-outline-offset-2 focus-visible:after:outline-brand-700" wire:navigate.hover>{{ $product->name }}</a>
        </h3>
        @if ($product->vendor)
            <p @class([
                'inline-flex w-fit max-w-full min-w-0 items-center gap-1 rounded-full py-0.5 text-[0.6875rem] leading-snug font-medium @[15rem]:text-xs',
                'bg-emerald-50 pr-2 pl-1 text-emerald-900 ring-1 ring-emerald-700/15' => $product->isVerifiedSupplier,
                'text-slate-600' => ! $product->isVerifiedSupplier,
            ])>
                @if ($product->isVerifiedSupplier)
                    <span class="shrink-0 text-emerald-700" title="Verified supplier">
                        @svg('heroicon-s-check-badge', 'size-3.5', ['aria-hidden' => 'true'])
                        <span class="sr-only">Verified supplier</span>
                    </span>
                @endif
                <span class="truncate">{{ $product->vendor->name }}</span>
            </p>
        @endif
        <div class="mt-auto border-t border-slate-100 pt-2.5">
            <p class="text-[0.95rem] leading-tight font-semibold tracking-[-0.02em] wrap-anywhere text-slate-950 tabular-nums @[15rem]:text-base">
                @if ($price !== null)
                    {{ $price }}
                    <span class="inline-block max-w-full text-xs font-medium tracking-normal text-slate-600">/ {{ $product->unit }}</span>
                @else
                    Price on request
                @endif
            </p>
            @if ($minimum !== null)
                <p class="product-card-moq mt-2 inline-flex w-fit max-w-full items-center gap-1.5 rounded-lg bg-slate-100 px-2 py-1 text-[0.6875rem] leading-snug font-medium wrap-anywhere text-slate-700 @[15rem]:rounded-full @[15rem]:text-xs">
                    @svg('heroicon-o-cube', 'size-3.5 shrink-0 text-slate-500', ['aria-hidden' => 'true'])
                    <span>{{ $minimumLabel }} {{ \App\Support\Storefront\Formats::quantity($minimum, $product->unit) }}</span>
                </p>
            @endif
        </div>
    </div>
</article>

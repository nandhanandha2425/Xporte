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
    $viewer = auth()->user();
    $heart = $viewer === null || $viewer->isCustomer();
@endphp
<article data-product-card class="product-card relative flex h-full min-w-0 flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm focus-within:border-brand-600">
    <div class="relative aspect-[4/3] overflow-hidden bg-slate-100">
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
        @if ($offeringTypes !== [])
            <ul aria-label="Sourcing options" @class(['absolute top-2 left-2 flex flex-wrap gap-1 sm:top-3 sm:left-3 sm:gap-1.5', 'right-15 sm:right-16' => $heart, 'right-2 sm:right-3' => ! $heart])>
                @foreach ($offeringTypes as $type)
                    <li class="rounded-full bg-white px-2 py-1 text-[0.67rem] leading-tight font-semibold text-slate-800 shadow-sm sm:px-2.5 sm:text-xs">{{ $type->getLabel() }}</li>
                @endforeach
            </ul>
        @endif
        @if ($heart)
            <x-storefront.wishlist-button :slug="$product->slug" :name="$product->name" class="absolute top-2 right-2 z-10 sm:top-3 sm:right-3" />
        @endif
        <span aria-hidden="true" class="product-card-arrow pointer-events-none absolute right-3 bottom-3 rounded-full bg-white p-2.5 text-slate-900 opacity-0 shadow-sm">
            @svg('heroicon-o-arrow-up-right', 'size-4')
        </span>
    </div>
    <div class="flex flex-1 flex-col gap-1.5 p-3 sm:gap-2 sm:p-4">
        <h3 class="min-w-0 text-sm leading-snug font-semibold text-slate-950 sm:text-base">
            <a href="{{ $href }}" class="line-clamp-2 after:absolute after:inset-0 focus-visible:outline-none focus-visible:after:rounded-2xl focus-visible:after:shadow-[inset_0_0_0_4px_white] focus-visible:after:outline-2 focus-visible:after:-outline-offset-2 focus-visible:after:outline-brand-700" wire:navigate.hover>{{ $product->name }}</a>
        </h3>
        @if ($product->vendor)
            <p class="flex min-w-0 items-center gap-1 text-xs text-slate-600">
                <span class="truncate">{{ $product->vendor->name }}</span>
                @if ($product->isVerifiedSupplier)
                    <span class="shrink-0 text-emerald-700" title="Verified supplier">
                        @svg('heroicon-o-check-badge', 'size-4', ['aria-hidden' => 'true'])
                        <span class="sr-only">Verified supplier</span>
                    </span>
                @endif
            </p>
        @endif
        <div class="mt-auto pt-2">
            <p class="text-sm font-semibold wrap-anywhere text-slate-950 sm:text-base">
                @if ($price !== null)
                    {{ $price }}
                    <span class="inline-block max-w-full text-xs font-normal text-slate-600">/ {{ $product->unit }}</span>
                @else
                    Price on request
                @endif
            </p>
            @if ($minimum !== null)
                <p class="product-card-moq mt-1.5 w-fit max-w-full rounded-md bg-slate-100 px-2 py-1 text-xs leading-snug wrap-anywhere text-slate-700">{{ $minimumLabel }} {{ \App\Support\Storefront\Formats::quantity($minimum, $product->unit) }}</p>
            @endif
        </div>
    </div>
</article>

<div data-product-gallery="{{ $product->slug }}" class="min-w-0 lg:sticky lg:top-36">
    @if ($activeImage !== null)
        <figure class="overflow-hidden rounded-3xl border border-slate-200 bg-white p-2 shadow-xl shadow-slate-900/5 sm:p-3">
            <img
                data-product-gallery-image
                src="{{ $activeImage['url'] }}"
                alt="{{ $activeImage['alt'] }}"
                @if ($activeImage['width']) width="{{ $activeImage['width'] }}" @endif
                @if ($activeImage['height']) height="{{ $activeImage['height'] }}" @endif
                fetchpriority="high"
                decoding="async"
                class="aspect-[5/4] w-full rounded-2xl bg-slate-50 object-contain"
            >
        </figure>
        @if (count($product->images) > 1)
            <nav aria-label="Product images" class="mt-4 flex flex-wrap gap-3">
                @foreach ($product->images as $index => $image)
                    <a
                        href="{{ $detailUrl(array_filter(['image' => $index + 1, 'offering' => $offering?->type->value])) }}"
                        data-product-gallery-thumb="{{ $index + 1 }}"
                        data-product-gallery-alt="{{ $image['alt'] }}"
                        wire:navigate.preserve-scroll
                        aria-label="View image {{ $index + 1 }}{{ $image['alt'] !== '' ? ': '.$image['alt'] : '' }}"
                        @if ($index === $imageIndex) aria-current="true" @endif
                        class="product-gallery-thumb block size-16 overflow-hidden rounded-2xl border-2 border-transparent bg-white shadow-sm ring-1 ring-slate-200 hover:ring-slate-400 aria-current:border-brand-600 aria-current:ring-0 sm:size-20"
                    >
                        <img
                            src="{{ $image['url'] }}"
                            alt=""
                            @if ($image['width']) width="{{ $image['width'] }}" @endif
                            @if ($image['height']) height="{{ $image['height'] }}" @endif
                            loading="lazy"
                            decoding="async"
                            class="size-full object-cover"
                        >
                    </a>
                @endforeach
            </nav>
        @endif
    @else
        <div class="grid aspect-[5/4] place-items-center rounded-3xl border border-slate-200 bg-slate-100 px-3 text-center text-sm text-slate-600">
            Product image unavailable
        </div>
    @endif
</div>

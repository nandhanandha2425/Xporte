<div class="min-w-0 lg:sticky lg:top-6">
    @if ($activeImage !== null)
        <figure class="overflow-hidden rounded-2xl border border-slate-200 bg-white">
            <img
                src="{{ $activeImage['url'] }}"
                alt="{{ $activeImage['alt'] }}"
                @if ($activeImage['width']) width="{{ $activeImage['width'] }}" @endif
                @if ($activeImage['height']) height="{{ $activeImage['height'] }}" @endif
                fetchpriority="high"
                decoding="async"
                class="aspect-[5/4] w-full object-contain"
            >
        </figure>
        @if (count($product->images) > 1)
            <nav aria-label="Product images" class="mt-3 flex flex-wrap gap-2">
                @foreach ($product->images as $index => $image)
                    <a
                        href="{{ $detailUrl(array_filter(['image' => $index + 1, 'offering' => $offering?->type->value])) }}"
                        aria-label="View image {{ $index + 1 }}{{ $image['alt'] !== '' ? ': '.$image['alt'] : '' }}"
                        @if ($index === $imageIndex) aria-current="true" @endif
                        @class([
                            'block size-14 overflow-hidden rounded-lg border bg-white sm:size-16',
                            'border-brand-600 ring-1 ring-brand-600' => $index === $imageIndex,
                            'border-slate-200 hover:border-slate-400' => $index !== $imageIndex,
                        ])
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
        <div class="grid aspect-[5/4] place-items-center rounded-2xl border border-slate-200 bg-slate-100 px-3 text-center text-sm text-slate-600">
            Product image unavailable
        </div>
    @endif
</div>

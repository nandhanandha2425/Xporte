<section id="categories" aria-labelledby="categories-heading" class="mx-auto max-w-7xl scroll-mt-6 px-4 py-12 sm:px-6 sm:py-16 lg:px-8">
    <div class="flex flex-wrap items-end justify-between gap-x-6 gap-y-3">
        <div>
            <h2 id="categories-heading" class="text-3xl font-bold tracking-[-0.04em] text-slate-950 sm:text-4xl">Browse categories</h2>
            <p class="mt-2 max-w-2xl text-sm leading-relaxed text-slate-600 sm:text-base">Find the products and suppliers for your next brief.</p>
        </div>
        @if ($categories->isNotEmpty())
            <a href="{{ route('storefront.categories.index') }}" class="inline-flex min-h-11 items-center gap-2 rounded-md text-sm font-semibold text-brand-700 hover:underline">
                All categories
                @svg('heroicon-o-arrow-right', 'size-4', ['aria-hidden' => 'true'])
            </a>
        @endif
    </div>
    @if ($categories->isEmpty())
        <p class="mt-5 rounded-xl border border-slate-200 bg-white p-5 text-sm text-slate-600">Categories will appear as the catalog grows.</p>
    @else
        {{-- Five categories fill one row on wide screens; any other number uses four columns. --}}
        <ul @class(['mt-5 grid grid-cols-2 gap-3 sm:gap-4', 'lg:grid-cols-5' => $categories->take(8)->count() === 5, 'lg:grid-cols-4' => $categories->take(8)->count() !== 5])>
            @foreach ($categories->take(8) as $category)
                @php
                    $slugs = collect($category->children)->pluck('slug')->prepend($category->slug)->all();
                    $image = $categoryCovers[$category->slug]
                        ?? $products->first(fn ($product) => in_array($product->category?->slug, $slugs, true) && $product->images !== [])?->images[0]
                        ?? null;
                @endphp
                <li class="min-w-0">
                    <a href="{{ route('storefront.categories.show', ['slug' => $category->slug]) }}" class="group relative isolate flex aspect-[4/3] flex-col justify-end overflow-hidden rounded-xl bg-linear-to-br from-[#173e57] to-[#091d31] p-3 text-white focus-visible:outline-2 focus-visible:-outline-offset-4 focus-visible:outline-white sm:aspect-[16/11] sm:p-4">
                        @if ($image)
                            <img src="{{ $image['url'] }}" alt="" loading="lazy" decoding="async" width="{{ $image['width'] ?? 480 }}" height="{{ $image['height'] ?? 360 }}" class="absolute inset-0 -z-20 h-full w-full object-cover">
                            <span aria-hidden="true" class="absolute inset-0 -z-10 bg-linear-to-t from-slate-950 via-slate-950/65 to-transparent"></span>
                        @else
                            @svg('heroicon-o-squares-2x2', 'absolute top-3 left-3 size-6 text-brand-200 sm:top-4 sm:left-4', ['aria-hidden' => 'true'])
                        @endif
                        <span class="flex items-end justify-between gap-2 text-sm font-bold leading-tight break-words group-hover:underline sm:text-base">
                            {{ $category->name }}
                            @svg('heroicon-o-arrow-up-right', 'size-4 shrink-0', ['aria-hidden' => 'true'])
                        </span>
                        @if ($category->children !== [])
                            <span class="mt-1 hidden text-xs text-slate-100 sm:line-clamp-1">{{ collect($category->children)->take(2)->pluck('name')->join(', ') }}</span>
                        @endif
                    </a>
                </li>
            @endforeach
        </ul>
    @endif
</section>

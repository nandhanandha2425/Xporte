{{--
    Browse categories as an editorial "bento" grid: with five categories the first is a tall feature tile and the rest
    fill the rows beside it. Each tile has a cover scene (public/images/storefront/categories/{slug}.webp, falling back to a
    photo from the category's products), a numbered tag, and a glass label that lifts on hover. Tiles rise in as the
    section scrolls into view (app.js, reduced motion excepted).
--}}
@php
    $tiles = $categories->take(8)->values();
    $bento = $tiles->count() === 5;
    // Where each tile goes on wide screens when there are five: [columns, rows].
    $bentoSpans = ['lg:col-span-5 lg:row-span-2', 'lg:col-span-4', 'lg:col-span-3', 'lg:col-span-3', 'lg:col-span-4'];
@endphp
<section id="categories" aria-labelledby="categories-heading" class="mx-auto max-w-7xl scroll-mt-6 px-4 py-14 sm:px-6 sm:py-20 lg:px-8">
    <div class="flex flex-wrap items-end justify-between gap-x-6 gap-y-4">
        <div>
            <p class="text-xs font-bold tracking-[0.18em] text-brand-700 uppercase">Shop by category</p>
            <h2 id="categories-heading" class="mt-3 text-3xl font-bold tracking-[-0.04em] text-slate-950 sm:text-5xl">Browse categories</h2>
            <p class="mt-3 max-w-2xl text-sm leading-relaxed text-slate-600 sm:text-base">From leather and knitwear to outerwear, apparel and accessories. Find the products and the showrooms behind them.</p>
        </div>
        @if ($categories->isNotEmpty())
            <a href="{{ route('storefront.categories.index') }}" class="group/all inline-flex min-h-11 items-center gap-2 rounded-full border border-slate-300 bg-white px-5 text-sm font-semibold text-slate-900 transition hover:border-brand-600 hover:text-brand-800">
                All categories
                @svg('heroicon-o-arrow-right', 'size-4 transition-transform group-hover/all:translate-x-1', ['aria-hidden' => 'true'])
            </a>
        @endif
    </div>

    @if ($categories->isEmpty())
        <p class="mt-6 rounded-xl border border-slate-200 bg-white p-5 text-sm text-slate-600">Categories will appear as the catalog grows.</p>
    @else
        <ul data-reveal @class([
            'mt-8 grid grid-cols-2 gap-3 sm:mt-10 sm:gap-4',
            'lg:auto-rows-[17.5rem] lg:grid-cols-12' => $bento,
            'lg:grid-cols-3' => ! $bento && $tiles->count() <= 3,
            'lg:grid-cols-4' => ! $bento && $tiles->count() > 3,
        ])>
            @foreach ($tiles as $index => $category)
                @php
                    $featured = $bento && $index === 0;
                    $slugs = collect($category->children)->pluck('slug')->prepend($category->slug)->all();
                    $artFile = 'images/storefront/categories/'.$category->slug.'.webp';
                    $image = file_exists(public_path($artFile)) ? ['url' => asset($artFile), 'width' => 1100, 'height' => 1100]
                        : ($categoryCovers[$category->slug]
                            ?? $products->first(fn ($product) => in_array($product->category?->slug, $slugs, true) && $product->images !== [])?->images[0]
                            ?? null);
                    $span = $bento ? $bentoSpans[$index] : '';
                @endphp
                <li @class(['storefront-reveal min-w-0', 'col-span-2' => $featured, $span])>
                    <a href="{{ route('storefront.categories.show', ['slug' => $category->slug]) }}" wire:navigate.hover
                        @class([
                            'group/tile relative isolate flex size-full flex-col justify-end overflow-hidden rounded-3xl bg-linear-to-br from-[#173e57] to-[#091d31] p-3 text-white shadow-sm ring-1 ring-slate-900/5 transition duration-300 hover:-translate-y-1 hover:shadow-2xl hover:shadow-slate-900/25 focus-visible:outline-2 focus-visible:-outline-offset-4 focus-visible:outline-white motion-reduce:transition-none motion-reduce:hover:translate-y-0 sm:p-4',
                            'aspect-[16/11] lg:aspect-auto' => $featured,
                            'aspect-[4/5] sm:aspect-[4/3] lg:aspect-auto' => ! $featured,
                        ])>
                        @if ($image)
                            <img src="{{ $image['url'] }}" alt="" loading="lazy" decoding="async" width="{{ $image['width'] ?? 1100 }}" height="{{ $image['height'] ?? 1100 }}" class="absolute inset-0 -z-20 size-full object-cover {{ $featured ? 'object-[50%_40%]' : 'object-[50%_24%]' }} transition duration-700 ease-out group-hover/tile:scale-110 motion-reduce:transition-none motion-reduce:group-hover/tile:scale-100">
                        @else
                            @svg('heroicon-o-squares-2x2', 'absolute top-4 right-4 size-6 text-brand-200', ['aria-hidden' => 'true'])
                        @endif
                        <span aria-hidden="true" class="absolute inset-0 -z-10 bg-linear-to-t from-slate-950/80 via-slate-950/10 to-slate-950/10 transition-opacity duration-300 group-hover/tile:opacity-90"></span>

                        <span class="absolute top-3 left-3 inline-flex min-h-8 items-center rounded-full border border-white/25 bg-slate-950/35 px-3 text-xs font-bold tracking-[0.14em] backdrop-blur-md sm:top-4 sm:left-4" aria-hidden="true">{{ str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT) }}</span>

                        <span class="relative flex items-end justify-between gap-3 rounded-2xl border border-white/20 bg-slate-950/40 p-3.5 backdrop-blur-md transition-transform duration-300 group-hover/tile:-translate-y-1 motion-reduce:transition-none sm:p-4">
                            <span class="min-w-0">
                                <span @class(['block leading-tight font-bold break-words', 'text-base sm:text-xl' => ! $featured, 'text-2xl sm:text-3xl' => $featured])>{{ $category->name }}</span>
                                <span class="mt-1 block text-xs text-slate-200 sm:text-sm">{{ count($category->children) }} {{ \Illuminate\Support\Str::plural('collection', count($category->children)) }}</span>
                                @if ($featured && $category->children !== [])
                                    <span class="mt-3 hidden flex-wrap gap-1.5 sm:flex">
                                        @foreach (array_slice($category->children, 0, 3) as $child)
                                            <span class="rounded-full bg-white/15 px-3 py-1 text-xs font-medium">{{ $child->name }}</span>
                                        @endforeach
                                    </span>
                                @endif
                            </span>
                            <span @class(['size-10 shrink-0 place-items-center rounded-full bg-white/15', 'hidden sm:grid' => ! $featured, 'grid' => $featured, 'text-white transition duration-300 group-hover/tile:bg-brand-600 group-hover/tile:rotate-45 motion-reduce:transition-none motion-reduce:group-hover/tile:rotate-0 sm:size-11'])>
                                @svg('heroicon-o-arrow-up-right', 'size-5', ['aria-hidden' => 'true'])
                            </span>
                        </span>
                    </a>
                </li>
            @endforeach
        </ul>
    @endif
</section>

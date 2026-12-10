@php
    /** @var list<array{category: \App\Domain\Catalog\PublicCategoryData, count: int, children: list<array{category: \App\Domain\Catalog\PublicCategoryData, count: int}>}> $groups */
    $breadcrumbs = [['Home', route('home')], ['Categories', null]];
    $formatCount = fn (int $count): string => \App\Support\Storefront\Formats::number($count).' '.Str::plural('product', $count);
@endphp

<x-layouts::app title="Product categories">
    <x-slot:meta>
        <x-storefront.seo
            title="Product categories"
            description="Browse every product category on the marketplace, from packaging to industrial supplies. Compare suppliers, minimum orders and lead times, then request one quotation."
            :canonical="route('storefront.categories.index')"
            :breadcrumbs="$breadcrumbs"
        />
    </x-slot:meta>

    <div class="border-b border-slate-200 bg-white">
        <div class="mx-auto max-w-7xl px-4 py-6 sm:px-6 sm:py-8 lg:px-8">
            <x-storefront.breadcrumbs :items="$breadcrumbs" class="mb-4" />
            <h1 class="text-3xl font-bold tracking-tight text-slate-950 sm:text-4xl">Product categories</h1>
            <p class="mt-2 max-w-3xl text-sm leading-6 text-slate-600 sm:text-base">Pick a category to compare products, minimum orders and lead times from our suppliers.</p>
        </div>
    </div>

    <div class="mx-auto max-w-7xl px-4 py-6 sm:px-6 sm:py-8 lg:px-8">
        @if ($groups === [])
            <div class="grid min-h-60 place-items-center rounded-xl border border-slate-200 bg-white px-5 py-12 text-center">
                <div class="max-w-sm">
                    <h2 class="text-lg font-bold tracking-tight text-slate-950">No categories yet</h2>
                    <p class="mt-2 text-sm leading-6 text-slate-600">Categories will appear here as the catalog grows. You can still send us a sourcing request.</p>
                    <a href="{{ route('storefront.quote') }}" data-quote-trigger class="mt-5 inline-flex min-h-11 items-center rounded-xl bg-brand-700 px-4 text-sm font-semibold text-white hover:bg-brand-800">Request a quote</a>
                </div>
            </div>
        @else
            <ul data-product-grid class="grid gap-3 sm:gap-4 md:grid-cols-2 xl:grid-cols-3">
                @foreach ($groups as $group)
                    @php
                        $category = $group['category'];
                    @endphp
                    <li class="flex flex-col rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5">
                        <div class="flex items-start gap-3">
                            <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-brand-50 text-brand-700">
                                @svg('heroicon-o-squares-2x2', 'size-5', ['aria-hidden' => 'true'])
                            </span>
                            <div class="min-w-0 flex-1">
                                <h2 class="text-lg leading-snug font-semibold break-words text-slate-950">
                                    <a href="{{ route('storefront.categories.show', ['slug' => $category->slug]) }}" class="inline-flex min-h-11 items-center hover:text-brand-800 hover:underline md:min-h-0" wire:navigate.hover>{{ $category->name }}</a>
                                </h2>
                                <p class="mt-0.5 text-sm text-slate-600">{{ $formatCount($group['count']) }}</p>
                            </div>
                        </div>

                        @if ($category->description !== null)
                            <p class="mt-3 line-clamp-2 text-sm leading-relaxed text-slate-600">{{ $category->description }}</p>
                        @endif

                        @if ($group['children'] !== [])
                            <ul aria-label="{{ $category->name }} subcategories" class="mt-4 divide-y divide-slate-100 border-y border-slate-100">
                                @foreach ($group['children'] as $child)
                                    <li>
                                        <a href="{{ route('storefront.categories.show', ['slug' => $child['category']->slug]) }}" class="group flex min-h-11 items-center justify-between gap-3 py-2 text-sm" wire:navigate.hover>
                                            <span class="min-w-0 font-medium break-words text-slate-800 group-hover:text-brand-800 group-hover:underline">{{ $child['category']->name }}</span>
                                            <span class="shrink-0 text-xs text-slate-600">{{ $formatCount($child['count']) }}</span>
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                        @endif

                        <a href="{{ route('storefront.categories.show', ['slug' => $category->slug]) }}" class="product-category-link mt-auto inline-flex min-h-11 items-center gap-2 self-start pt-3 text-sm font-semibold text-brand-700 hover:text-brand-800 hover:underline" wire:navigate.hover>
                            View all in {{ $category->name }}
                            @svg('heroicon-o-arrow-right', 'size-4 shrink-0', ['aria-hidden' => 'true'])
                        </a>
                    </li>
                @endforeach
            </ul>

            <section aria-labelledby="categories-quote-heading" class="mt-8 flex flex-col gap-4 rounded-2xl border border-slate-200 bg-[#f5f7fa] p-5 sm:flex-row sm:items-center sm:justify-between sm:p-6">
                <div>
                    <h2 id="categories-quote-heading" class="font-semibold text-slate-950">Can't find what you need?</h2>
                    <p class="mt-1 text-sm leading-relaxed text-slate-600">Describe the product and quantity. Our team will ask suitable suppliers for you.</p>
                </div>
                <a href="{{ route('storefront.quote') }}" data-quote-trigger class="inline-flex min-h-11 shrink-0 items-center justify-center rounded-xl bg-brand-700 px-5 text-sm font-semibold text-white transition hover:bg-brand-800 motion-reduce:transition-none">Request a quote</a>
            </section>
        @endif
    </div>
</x-layouts::app>

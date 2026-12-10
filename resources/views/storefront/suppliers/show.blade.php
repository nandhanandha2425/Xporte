@php
    /**
     * @var \App\Domain\Catalog\PublicVendorData $supplier
     * @var list<\App\Domain\Catalog\PublicCategoryData> $categories
     * @var \Illuminate\Pagination\LengthAwarePaginator $products
     */
    $breadcrumbs = [['Home', route('home')], ['Suppliers', route('storefront.suppliers.index')], [$supplier->name, null]];
    $kind = $supplier->businessType?->getLabel() ?? 'Supplier';
    $description = \Illuminate\Support\Str::limit(
        $supplier->description ?? $supplier->name.' is a '.\Illuminate\Support\Str::lower($kind).' on the marketplace. Browse their products and request a quotation through our team.',
        300,
    );
    $facts = array_filter([
        $kind,
        $supplier->yearsInBusiness !== null ? $supplier->yearsInBusiness.' '.Str::plural('year', $supplier->yearsInBusiness).' in business' : null,
        \App\Support\Storefront\Formats::number($supplier->productCount).' '.Str::plural('product', $supplier->productCount),
    ]);
@endphp

<x-layouts::app :title="$supplier->name">
    <x-slot:meta>
        <x-storefront.seo
            :title="$supplier->name"
            :description="$description"
            :canonical="$canonical"
            :image="$supplier->logoUrl === null ? null : url($supplier->logoUrl)"
            type="profile"
            :breadcrumbs="$breadcrumbs"
            :structured-data="[$structuredData]"
        />
    </x-slot:meta>

    <div class="border-b border-slate-200 bg-white">
        <div class="mx-auto max-w-7xl px-4 py-6 sm:px-6 sm:py-8 lg:px-8">
            <x-storefront.breadcrumbs :items="$breadcrumbs" class="mb-5" />

            <div class="flex flex-col gap-5 sm:flex-row sm:items-start sm:justify-between">
                <div class="flex min-w-0 items-start gap-4">
                    @if ($supplier->logoUrl !== null)
                        <img src="{{ $supplier->logoUrl }}" alt="{{ $supplier->name }} logo" width="80" height="80" class="size-16 shrink-0 rounded-2xl border border-slate-200 bg-white object-contain sm:size-20">
                    @else
                        <span aria-hidden="true" class="grid size-16 shrink-0 place-items-center rounded-2xl bg-slate-100 text-2xl font-bold text-slate-800 sm:size-20 sm:text-3xl">
                            {{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($supplier->name, 0, 1)) }}
                        </span>
                    @endif
                    <div class="min-w-0">
                        <p class="text-xs font-bold tracking-[0.14em] text-brand-700 uppercase">Supplier profile</p>
                        <h1 class="mt-1 text-2xl font-bold tracking-tight break-words text-slate-950 sm:text-3xl">{{ $supplier->name }}</h1>
                        <ul class="mt-2 flex flex-wrap items-center gap-x-2 gap-y-1 text-sm text-slate-600">
                            @if ($supplier->isVerified)
                                <li class="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-800">
                                    @svg('heroicon-s-check-badge', 'size-4', ['aria-hidden' => 'true'])
                                    Verified supplier
                                </li>
                            @endif
                            @foreach ($facts as $fact)
                                <li class="inline-flex items-center gap-2">
                                    @if (! $loop->first || $supplier->isVerified)
                                        <span aria-hidden="true" class="text-slate-400">·</span>
                                    @endif
                                    {{ $fact }}
                                </li>
                            @endforeach
                        </ul>
                    </div>
                </div>

                <a href="{{ route('storefront.quote') }}" data-quote-trigger class="inline-flex min-h-11 shrink-0 items-center justify-center gap-2 self-start rounded-xl bg-brand-700 px-5 text-sm font-semibold text-white transition hover:bg-brand-800 motion-reduce:transition-none">
                    Request a quote
                    @svg('heroicon-o-arrow-up-right', 'size-4 shrink-0', ['aria-hidden' => 'true'])
                </a>
            </div>

            <p class="mt-5 max-w-3xl text-sm leading-relaxed text-slate-600">
                Quotations for this supplier are handled by our marketplace team, who confirm prices, minimum orders and delivery with them for you.
            </p>
        </div>
    </div>

    <div class="mx-auto grid max-w-7xl gap-6 px-4 py-6 sm:px-6 sm:py-8 lg:grid-cols-[20rem_minmax(0,1fr)] lg:px-8">
        <aside class="flex flex-col gap-4 lg:self-start">
            <section aria-labelledby="supplier-about" class="rounded-2xl border border-slate-200 bg-white p-4 sm:p-5">
                <h2 id="supplier-about" class="font-bold text-slate-950">About {{ $supplier->name }}</h2>
                @if ($supplier->description !== null)
                    <p class="mt-2 text-sm leading-relaxed whitespace-pre-line text-slate-700">{{ $supplier->description }}</p>
                @endif
                <dl class="mt-4 grid grid-cols-2 gap-3 border-t border-slate-100 pt-4 text-sm">
                    <div>
                        <dt class="text-xs text-slate-600">Business type</dt>
                        <dd class="mt-0.5 font-semibold text-slate-900">{{ $kind }}</dd>
                    </div>
                    @if ($supplier->yearEstablished !== null)
                        <div>
                            <dt class="text-xs text-slate-600">Established</dt>
                            <dd class="mt-0.5 font-semibold text-slate-900">{{ $supplier->yearEstablished }}</dd>
                        </div>
                    @endif
                </dl>
                @if ($categories !== [])
                    <h3 class="mt-4 border-t border-slate-100 pt-4 text-xs text-slate-600">Categories</h3>
                    <ul class="mt-2 flex flex-wrap gap-2">
                        @foreach ($categories as $category)
                            <li><a href="{{ route('storefront.categories.show', ['slug' => $category->slug]) }}" class="inline-flex min-h-8 items-center rounded-full border border-slate-200 px-3 text-xs font-medium text-slate-700 hover:border-brand-200 hover:bg-brand-50 hover:text-brand-800" wire:navigate.hover>{{ $category->name }}</a></li>
                        @endforeach
                    </ul>
                @endif
            </section>

            @if ($supplier->videoUrl !== null)
                <section aria-labelledby="supplier-video" class="rounded-2xl border border-slate-200 bg-white p-4 sm:p-5">
                    <h2 id="supplier-video" class="mb-3 font-bold text-slate-950">Company video</h2>
                    <video src="{{ $supplier->videoUrl }}" title="{{ $supplier->name }} video" class="aspect-video w-full rounded-xl bg-slate-950" controls playsinline preload="metadata"></video>
                </section>
            @elseif ($supplier->youtubeVideoId !== null)
                <section aria-labelledby="supplier-video" class="rounded-2xl border border-slate-200 bg-white p-4 sm:p-5">
                    <h2 id="supplier-video" class="mb-3 font-bold text-slate-950">Company video</h2>
                    <iframe
                        src="https://www.youtube-nocookie.com/embed/{{ $supplier->youtubeVideoId }}?rel=0"
                        title="{{ $supplier->name }} video"
                        class="aspect-video w-full rounded-xl bg-slate-950"
                        loading="lazy"
                        referrerpolicy="strict-origin-when-cross-origin"
                        allowfullscreen
                    ></iframe>
                </section>
            @endif
        </aside>

        <section aria-labelledby="supplier-products" class="min-w-0">
            <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 id="supplier-products" class="text-lg font-bold tracking-tight text-slate-950">Products from {{ $supplier->name }}</h2>
                    @if ($showPrices && $products->isNotEmpty())
                        <p class="mt-0.5 text-xs text-slate-600">Indicative prices per unit, excluding GST</p>
                    @endif
                </div>
                @if ($products->total() > 1)
                    <a href="{{ route('storefront.products.index', ['supplier' => $supplier->slug]) }}" class="inline-flex min-h-11 items-center gap-2 text-sm font-semibold text-brand-700 hover:text-brand-800 hover:underline" wire:navigate.hover>
                        Filter these products
                        @svg('heroicon-o-adjustments-horizontal', 'size-4 shrink-0', ['aria-hidden' => 'true'])
                    </a>
                @endif
            </div>

            @if ($products->isEmpty())
                <div class="grid min-h-60 place-items-center rounded-xl border border-slate-200 bg-white px-5 py-12 text-center">
                    <div class="max-w-sm">
                        <h3 class="text-lg font-bold tracking-tight text-slate-950">No published products yet</h3>
                        <p class="mt-2 text-sm leading-6 text-slate-600">This supplier's products will appear here once they are approved. You can still request a quotation.</p>
                    </div>
                </div>
            @else
                <ul class="grid grid-cols-1 gap-3 min-[360px]:grid-cols-2 sm:gap-4 xl:grid-cols-3">
                    @foreach ($products as $product)
                        <li><x-storefront.product-card :product="$product" :show-prices="$showPrices" /></li>
                    @endforeach
                </ul>
                @if ($products->hasPages())
                    <div class="mt-8">{{ $products->links() }}</div>
                @endif
            @endif
        </section>
    </div>
</x-layouts::app>

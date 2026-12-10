@php
    use App\Support\Storefront\Formats;

    $breadcrumbs = [['Home', route('home')], ['Suppliers', route('storefront.suppliers.index')], [$supplier->name, null]];
    $kind = $supplier->businessType?->getLabel() ?? 'Supplier';
    $description = Str::limit($supplier->description ?? $supplier->name.' offers published products through XPORTE. Explore the showroom and send a sourcing inquiry.', 300);
    $inquiryUrl = route('home', ['supplier' => $supplier->slug]).'#inquiry';
    $cover = $gallery[0] ?? null;
    $hasVideo = $supplier->videoUrl !== null || $supplier->youtubeVideoId !== null;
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

    <div class="bg-white">
        <div class="mx-auto max-w-7xl px-4 py-5 sm:px-6 lg:px-8">
            <x-storefront.breadcrumbs :items="$breadcrumbs" />
        </div>
        <header class="relative isolate overflow-hidden bg-slate-950 text-white">
            @if ($cover)
                <img src="{{ $cover['url'] }}" alt="" width="1280" height="720" fetchpriority="high" class="absolute inset-0 -z-20 h-full w-full object-cover">
            @endif
            <div class="absolute inset-0 -z-10 bg-linear-to-r from-slate-950 via-slate-950/90 to-slate-950/45" aria-hidden="true"></div>
            <div class="mx-auto flex min-h-72 max-w-7xl flex-col justify-center gap-5 px-4 py-10 sm:px-6 lg:px-8">
                <div class="flex items-start gap-4">
                    @if ($supplier->logoUrl !== null)
                        <img src="{{ $supplier->logoUrl }}" alt="" width="72" height="72" class="size-14 shrink-0 rounded-xl bg-white object-contain sm:size-18">
                    @endif
                    <div class="min-w-0">
                        <p class="text-sm font-medium text-slate-200">Supplier profile</p>
                        <h1 class="mt-1 break-words text-3xl font-bold leading-tight tracking-tight sm:text-5xl">{{ $supplier->name }}</h1>
                        <ul class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-2 text-sm text-slate-200">
                            @if ($supplier->isVerified)
                                <li class="inline-flex items-center gap-1 rounded-full bg-brand-100 px-2.5 py-1 text-xs font-semibold text-brand-800">
                                    @svg('heroicon-s-check-badge', 'size-4', ['aria-hidden' => 'true'])
                                    Verified supplier
                                </li>
                            @endif
                            <li>{{ $kind }}</li>
                            @if ($supplier->countryCode)
                                <li><span aria-hidden="true">{{ Formats::flag($supplier->countryCode) }}</span> {{ Formats::country($supplier->countryCode) }}</li>
                            @endif
                            @if ($supplier->yearsInBusiness !== null)
                                <li>{{ $supplier->yearsInBusiness }} {{ Str::plural('year', $supplier->yearsInBusiness) }} in business</li>
                            @endif
                        </ul>
                    </div>
                </div>
                <div class="flex flex-wrap gap-3">
                    <a href="{{ $inquiryUrl }}" class="inline-flex min-h-11 items-center gap-2 rounded-lg bg-brand-700 px-4 text-sm font-semibold text-white hover:bg-brand-800">
                        Send an inquiry
                        @svg('heroicon-o-arrow-up-right', 'size-4', ['aria-hidden' => 'true'])
                    </a>
                    <a href="#supplier-products" class="inline-flex min-h-11 items-center gap-2 rounded-lg border border-white/50 px-4 text-sm font-semibold text-white hover:bg-white/15">View products</a>
                    @if ($hasVideo)
                        <a href="#supplier-video" class="inline-flex min-h-11 items-center gap-2 rounded-lg border border-white/50 px-4 text-sm font-semibold text-white hover:bg-white/15">
                            @svg('heroicon-s-play', 'size-4', ['aria-hidden' => 'true'])
                            Watch tour
                        </a>
                    @endif
                </div>
            </div>
        </header>
    </div>

    <div class="mx-auto max-w-7xl px-4 py-9 sm:px-6 lg:px-8">
        <div class="grid items-start gap-6 lg:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)]">
            <section aria-labelledby="supplier-showroom" class="min-w-0">
                <h2 id="supplier-showroom" class="mb-4 text-2xl font-bold tracking-tight text-slate-950">Virtual showroom</h2>
                @if ($hasVideo)
                    <div id="supplier-video" class="scroll-mt-28 overflow-hidden rounded-2xl border border-slate-200 bg-slate-950">
                        @if ($supplier->videoUrl !== null)
                            <video src="{{ $supplier->videoUrl }}" @if ($cover) poster="{{ $cover['url'] }}" @endif title="{{ $supplier->name }} showroom tour" class="aspect-video w-full" controls playsinline preload="none"></video>
                        @else
                            <iframe
                                src="https://www.youtube-nocookie.com/embed/{{ $supplier->youtubeVideoId }}?rel=0"
                                title="{{ $supplier->name }} showroom tour"
                                class="aspect-video w-full"
                                loading="lazy"
                                referrerpolicy="strict-origin-when-cross-origin"
                                allowfullscreen
                            ></iframe>
                        @endif
                    </div>
                @elseif ($cover)
                    <img src="{{ $cover['url'] }}" alt="{{ $cover['alt'] }}" width="800" height="450" decoding="async" class="aspect-video w-full rounded-2xl object-cover">
                @else
                    <div class="grid min-h-48 place-items-center rounded-2xl border border-slate-200 bg-slate-50 p-6 text-center text-sm text-slate-700">
                        <div>
                            @svg('heroicon-o-building-storefront', 'mx-auto mb-3 size-8 text-slate-500', ['aria-hidden' => 'true'])
                            This supplier hasn’t published showroom photos or a video yet.
                        </div>
                    </div>
                @endif
                @if ($gallery !== [])
                    <h3 class="mt-5 font-semibold text-slate-950">Photo gallery</h3>
                    <ul class="mt-3 flex snap-x gap-3 overflow-x-auto pb-2" aria-label="{{ $supplier->name }} showroom photos">
                        @foreach ($gallery as $image)
                            <li class="min-w-0 shrink-0 basis-[44%] snap-start sm:basis-[29%]">
                                <a href="{{ $image['url'] }}" class="block rounded-lg text-sm font-semibold text-slate-800 hover:text-brand-800 hover:underline">
                                    <img src="{{ $image['url'] }}" alt="{{ $image['alt'] }}" width="240" height="150" loading="lazy" decoding="async" class="aspect-[8/5] w-full rounded-lg border border-slate-200 object-cover">
                                    <span class="mt-1 block truncate">{{ $image['caption'] }}</span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            <section aria-labelledby="supplier-about" class="rounded-2xl border border-slate-200 bg-white p-5 sm:p-6">
                <h2 id="supplier-about" class="text-xl font-bold tracking-tight text-slate-950">About {{ $supplier->name }}</h2>
                @if ($supplier->description !== null)
                    <p class="mt-3 whitespace-pre-line break-words text-sm leading-relaxed text-slate-700">{{ $supplier->description }}</p>
                @endif
                <dl class="mt-5 grid grid-cols-2 gap-4 border-t border-slate-200 pt-5 text-sm">
                    <div>
                        <dt class="text-xs text-slate-600">Business type</dt>
                        <dd class="mt-1 font-semibold text-slate-950">{{ $kind }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-600">Published products</dt>
                        <dd class="mt-1 font-semibold text-slate-950">{{ Formats::number($supplier->productCount) }}</dd>
                    </div>
                    @if ($supplier->yearEstablished !== null)
                        <div>
                            <dt class="text-xs text-slate-600">Established</dt>
                            <dd class="mt-1 font-semibold text-slate-950">{{ $supplier->yearEstablished }}</dd>
                        </div>
                    @endif
                    @if ($minimumOrder !== null)
                        <div>
                            <dt class="text-xs text-slate-600">Minimum order from</dt>
                            <dd class="mt-1 font-semibold text-slate-950">{{ Formats::quantity($minimumOrder['quantity'], $minimumOrder['unit']) }}</dd>
                        </div>
                    @endif
                    @if ($leadTime !== null)
                        <div>
                            <dt class="text-xs text-slate-600">Lead time from</dt>
                            <dd class="mt-1 font-semibold text-slate-950">{{ $leadTime }} {{ Str::plural('day', $leadTime) }}</dd>
                        </div>
                    @endif
                </dl>
                @if ($capabilities !== [])
                    <h3 class="mt-5 border-t border-slate-200 pt-5 text-sm font-semibold text-slate-950">Sourcing capabilities</h3>
                    <ul class="mt-2 space-y-1.5 text-sm text-slate-700">
                        @foreach ($capabilities as $capability)
                            <li class="flex items-start gap-2">
                                @svg('heroicon-o-check-circle', 'size-5 shrink-0 text-brand-800', ['aria-hidden' => 'true'])
                                {{ $capability === \App\Enums\OfferingType::WhiteLabeling ? 'Private label manufacturing' : $capability->getLabel() }}
                            </li>
                        @endforeach
                    </ul>
                @endif
                @if ($certifications !== [])
                    <h3 class="mt-5 border-t border-slate-200 pt-5 text-sm font-semibold text-slate-950">Listed product certifications</h3>
                    <ul class="mt-2 flex flex-wrap gap-2">
                        @foreach ($certifications as $certification)
                            <li class="rounded-md bg-brand-50 px-2.5 py-1 text-xs font-semibold text-brand-800">{{ $certification }}</li>
                        @endforeach
                    </ul>
                @endif
                @if ($categories !== [])
                    <h3 class="mt-5 border-t border-slate-200 pt-5 text-sm font-semibold text-slate-950">Product categories</h3>
                    <ul class="mt-2 flex flex-wrap gap-2">
                        @foreach ($categories as $category)
                            <li><a href="{{ route('storefront.products.index', ['supplier' => $supplier->slug, 'category' => $category->slug]) }}" class="inline-flex min-h-8 items-center rounded-full border border-slate-300 px-3 text-xs font-semibold text-slate-700 hover:border-brand-700 hover:bg-brand-50 hover:text-brand-800" wire:navigate.hover>{{ $category->name }}</a></li>
                        @endforeach
                    </ul>
                @endif
                <div class="mt-5 border-t border-slate-200 pt-5">
                    <p class="text-sm leading-relaxed text-slate-700">XPORTE handles your inquiry and confirms pricing, quantities and lead times with the supplier.</p>
                    <a href="{{ route('storefront.quote') }}" data-quote-trigger class="mt-3 inline-flex min-h-11 items-center gap-2 rounded-lg border border-brand-700 px-4 text-sm font-semibold text-brand-800 hover:bg-brand-50">
                        Request a quote
                        @svg('heroicon-o-arrow-up-right', 'size-4', ['aria-hidden' => 'true'])
                    </a>
                </div>
            </section>
        </div>

        <section id="supplier-products" aria-labelledby="supplier-products-title" class="mt-12 min-w-0 scroll-mt-28 border-t border-slate-200 pt-7">
            <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 id="supplier-products-title" class="text-2xl font-bold tracking-tight text-slate-950">Products from {{ $supplier->name }}</h2>
                    @if ($showPrices && $products->isNotEmpty())
                        <p class="mt-1 text-xs text-slate-600">Indicative prices per unit, excluding GST</p>
                    @endif
                </div>
                @if ($products->total() > 1)
                    <a href="{{ route('storefront.products.index', ['supplier' => $supplier->slug]) }}" class="inline-flex min-h-11 items-center gap-2 text-sm font-semibold text-brand-800 hover:text-brand-800 hover:underline" wire:navigate.hover>
                        Filter these products
                        @svg('heroicon-o-adjustments-horizontal', 'size-4 shrink-0', ['aria-hidden' => 'true'])
                    </a>
                @endif
            </div>

            @if ($products->isEmpty())
                <div class="grid min-h-48 place-items-center rounded-2xl border border-slate-200 bg-white px-5 py-10 text-center">
                    <div class="max-w-sm">
                        <h3 class="text-lg font-bold tracking-tight text-slate-950">No published products yet</h3>
                        <p class="mt-2 text-sm leading-6 text-slate-600">You can still send an inquiry about this supplier.</p>
                    </div>
                </div>
            @else
                <ul class="grid grid-cols-1 gap-3 min-[360px]:grid-cols-2 sm:gap-4 lg:grid-cols-3 xl:grid-cols-4">
                    @foreach ($products as $product)
                        <li><x-storefront.product-card :product="$product" :show-prices="$showPrices" /></li>
                    @endforeach
                </ul>
                @if ($products->hasPages())
                    <div class="mt-8">{{ $products->fragment('supplier-products')->links() }}</div>
                @endif
            @endif
        </section>
    </div>
</x-layouts::app>

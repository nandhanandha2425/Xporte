@php
    use App\Support\Storefront\Formats;

    $breadcrumbs = [['Home', route('home')], ['Suppliers', route('storefront.suppliers.index')], [$supplier->name, null]];
    $kind = $supplier->businessType?->getLabel() ?? 'Supplier';
    $description = Str::limit($supplier->description ?? $supplier->name.' offers published products through XPORTE. Explore the showroom and send a sourcing inquiry.', 300);
    $inquiryUrl = route('home', ['supplier' => $supplier->slug]).'#inquiry';
    $cover = $gallery[0] ?? null;
    $hasVideo = $supplier->videoUrl !== null || $supplier->youtubeVideoId !== null;
    $initial = Str::upper(Str::substr($supplier->name, 0, 1));
    $tagline = $supplier->description === null ? null : Str::limit(trim(preg_replace('/\s+/', ' ', $supplier->description)), 190);
    $stats = array_values(array_filter([
        $supplier->yearsInBusiness === null ? null : ['icon' => 'heroicon-o-calendar-days', 'label' => 'In business', 'value' => $supplier->yearsInBusiness.' '.Str::plural('year', $supplier->yearsInBusiness)],
        ['icon' => 'heroicon-o-cube', 'label' => 'Published products', 'value' => Formats::number($supplier->productCount)],
        $minimumOrder === null ? null : ['icon' => 'heroicon-o-shopping-bag', 'label' => 'Minimum order from', 'value' => Formats::quantity($minimumOrder['quantity'], $minimumOrder['unit'])],
        $leadTime === null ? null : ['icon' => 'heroicon-o-clock', 'label' => 'Lead time from', 'value' => $leadTime.' '.Str::plural('day', $leadTime)],
    ]));
    $bento = in_array(count($gallery), [3, 6], true);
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

    <div class="relative isolate overflow-hidden bg-[#071524] text-white">
        @if ($cover)
            <img src="{{ $cover['url'] }}" alt="" width="1280" height="720" fetchpriority="high" class="pbanner-img absolute inset-0 -z-30 h-full w-full object-cover">
        @endif
        <div aria-hidden="true" class="absolute inset-0 -z-20 bg-gradient-to-r from-[#071524] via-[#071524]/90 to-[#071524]/40"></div>
        <div aria-hidden="true" class="absolute inset-0 -z-20 bg-gradient-to-t from-[#071524] via-transparent to-[#071524]/50"></div>
        <div aria-hidden="true" class="pbanner-orb pbanner-orb-a"></div>
        <div aria-hidden="true" class="pbanner-orb pbanner-orb-b"></div>
        <div aria-hidden="true" class="absolute inset-0 -z-10 bg-[linear-gradient(rgb(255_255_255/0.04)_1px,transparent_1px),linear-gradient(90deg,rgb(255_255_255/0.04)_1px,transparent_1px)] [background-size:56px_56px] [mask-image:linear-gradient(to_right,black,transparent_75%)]"></div>

        <header class="mx-auto max-w-7xl px-4 pt-5 pb-8 sm:px-6 sm:pt-6 sm:pb-10 lg:px-8 lg:pb-12">
            <x-storefront.breadcrumbs :items="$breadcrumbs" dark class="pbanner-in mb-6 sm:mb-10" />

            <div class="pbanner-in flex flex-col gap-6 [animation-delay:100ms] sm:flex-row sm:items-center sm:gap-8">
                @if ($supplier->logoUrl !== null)
                    <img src="{{ $supplier->logoUrl }}" alt="" width="128" height="128" class="size-20 shrink-0 rounded-3xl bg-white object-contain p-2 shadow-2xl shadow-black/40 ring-4 ring-white/20 sm:size-32 sm:p-3">
                @else
                    <span aria-hidden="true" class="grid size-20 shrink-0 place-items-center rounded-3xl bg-gradient-to-br from-brand-500 to-brand-800 text-4xl font-bold shadow-2xl shadow-black/40 ring-4 ring-white/20 sm:size-32 sm:text-6xl">{{ $initial }}</span>
                @endif
                <div class="min-w-0 max-w-3xl">
                    <p class="inline-flex items-center gap-2 text-xs font-bold tracking-[0.2em] text-brand-200 uppercase">
                        <span class="h-px w-8 bg-brand-500" aria-hidden="true"></span>
                        Supplier profile
                    </p>
                    <h1 class="mt-2 break-words text-3xl font-bold leading-tight tracking-tight sm:text-5xl">{{ $supplier->name }}</h1>
                    <ul class="mt-4 flex flex-wrap items-center gap-2 text-sm text-slate-100">
                        @if ($supplier->isVerified)
                            <li class="inline-flex items-center gap-1.5 rounded-full bg-brand-100 px-3 py-1 text-xs font-semibold text-brand-800">
                                @svg('heroicon-s-check-badge', 'size-4', ['aria-hidden' => 'true'])
                                Verified supplier
                            </li>
                        @endif
                        <li class="inline-flex items-center gap-1.5 rounded-full border border-white/20 bg-white/10 px-3 py-1 text-xs font-semibold backdrop-blur-md">
                            @svg('heroicon-o-building-storefront', 'size-4', ['aria-hidden' => 'true'])
                            {{ $kind }}
                        </li>
                        @if ($supplier->countryCode)
                            <li class="inline-flex items-center gap-1.5 rounded-full border border-white/20 bg-white/10 px-3 py-1 text-xs font-semibold backdrop-blur-md"><span aria-hidden="true">{{ Formats::flag($supplier->countryCode) }}</span> {{ Formats::country($supplier->countryCode) }}</li>
                        @endif
                    </ul>
                    @if ($tagline !== null)
                        <p class="mt-4 max-w-2xl text-base leading-relaxed text-slate-200">{{ $tagline }}</p>
                    @endif
                </div>
            </div>

            <div class="pbanner-in mt-7 flex flex-wrap gap-3 [animation-delay:200ms]">
                <a href="{{ $inquiryUrl }}" class="inline-flex min-h-12 items-center gap-2 rounded-full bg-gradient-to-br from-brand-500 to-brand-700 px-6 text-sm font-semibold text-white shadow-lg shadow-black/30 transition hover:from-brand-600 hover:to-brand-800">
                    Send an inquiry
                    @svg('heroicon-o-arrow-up-right', 'size-4', ['aria-hidden' => 'true'])
                </a>
                <a href="#supplier-products" class="inline-flex min-h-12 items-center gap-2 rounded-full border border-white/30 bg-white/10 px-6 text-sm font-semibold text-white backdrop-blur-md transition hover:bg-white/20">View products</a>
                @if ($hasVideo)
                    <a href="#supplier-video" class="inline-flex min-h-12 items-center gap-2 rounded-full border border-white/30 bg-white/10 px-6 text-sm font-semibold text-white backdrop-blur-md transition hover:bg-white/20">
                        @svg('heroicon-s-play', 'size-4', ['aria-hidden' => 'true'])
                        Watch tour
                    </a>
                @endif
            </div>

            <dl class="pbanner-in mt-8 grid grid-cols-2 gap-3 [animation-delay:300ms] lg:max-w-4xl lg:grid-cols-4">
                @foreach ($stats as $stat)
                    <div class="rounded-2xl border border-white/15 bg-white/10 p-4 backdrop-blur-md">
                        <dt class="flex items-center gap-2 text-xs font-medium text-slate-200">
                            @svg($stat['icon'], 'size-4 shrink-0 text-brand-200', ['aria-hidden' => 'true'])
                            {{ $stat['label'] }}
                        </dt>
                        <dd class="mt-1.5 text-xl font-bold tracking-tight text-white sm:text-2xl">{{ $stat['value'] }}</dd>
                    </div>
                @endforeach
            </dl>
        </header>
    </div>

    <div class="mx-auto max-w-7xl px-4 py-10 sm:px-6 lg:px-8 lg:py-14">
        <div class="grid items-start gap-8 lg:grid-cols-[minmax(0,1.65fr)_minmax(0,1fr)] lg:gap-10">
            <section aria-labelledby="supplier-showroom" class="min-w-0">
                <p class="inline-flex items-center gap-2 text-xs font-bold tracking-[0.2em] text-brand-700 uppercase">
                    <span class="h-px w-8 bg-brand-500" aria-hidden="true"></span>
                    Take a look inside
                </p>
                <h2 id="supplier-showroom" class="mt-1 mb-5 text-2xl font-bold tracking-tight text-slate-950 sm:text-3xl">Virtual showroom</h2>
                @if ($hasVideo)
                    <div id="supplier-video" class="scroll-mt-28 overflow-hidden rounded-3xl bg-slate-950 shadow-2xl shadow-slate-900/20 ring-1 ring-slate-900/10">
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
                    <img src="{{ $cover['url'] }}" alt="{{ $cover['alt'] }}" width="800" height="450" decoding="async" class="aspect-video w-full rounded-3xl object-cover shadow-2xl shadow-slate-900/20 ring-1 ring-slate-900/10">
                @else
                    <div class="grid min-h-56 place-items-center rounded-3xl border border-dashed border-slate-300 bg-slate-50 p-6 text-center text-sm text-slate-700">
                        <div>
                            @svg('heroicon-o-building-storefront', 'mx-auto mb-3 size-8 text-slate-500', ['aria-hidden' => 'true'])
                            This supplier hasn’t published showroom photos or a video yet.
                        </div>
                    </div>
                @endif

                @if ($gallery !== [])
                    <h3 class="mt-8 mb-4 text-lg font-bold tracking-tight text-slate-950">Photo gallery</h3>
                    <ul @class(['grid grid-cols-2 gap-3 sm:gap-4', 'sm:grid-cols-3' => count($gallery) > 2]) aria-label="{{ $supplier->name }} showroom photos">
                        @foreach ($gallery as $image)
                            <li @class(['min-w-0', 'col-span-2 row-span-2' => $bento && $loop->first])>
                                <a href="{{ $image['url'] }}" class="group relative block h-full overflow-hidden rounded-2xl bg-slate-100 ring-1 ring-slate-900/10 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-700">
                                    <img src="{{ $image['url'] }}" alt="{{ $image['alt'] }}" width="480" height="360" loading="lazy" decoding="async" @class(['w-full object-cover transition duration-500 group-hover:scale-105', 'aspect-[4/3]' => ! ($bento && $loop->first), 'aspect-[4/3] sm:aspect-auto sm:h-full' => $bento && $loop->first])>
                                    <span class="absolute inset-x-0 bottom-0 truncate bg-gradient-to-t from-slate-950/80 to-transparent px-3 pt-8 pb-2.5 text-sm font-semibold text-white">{{ $image['caption'] }}</span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            <div class="min-w-0 space-y-5">
                <section aria-labelledby="supplier-about" class="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-sm">
                    <div class="h-1.5 bg-gradient-to-r from-brand-500 via-brand-600 to-brand-800" aria-hidden="true"></div>
                    <div class="p-6 sm:p-7">
                        <h2 id="supplier-about" class="text-xl font-bold tracking-tight text-slate-950">About {{ $supplier->name }}</h2>
                        @if ($supplier->description !== null)
                            <p class="mt-3 whitespace-pre-line break-words text-sm leading-relaxed text-slate-700">{{ $supplier->description }}</p>
                        @endif
                        <dl class="mt-5 grid grid-cols-2 gap-3 text-sm">
                            <div class="rounded-2xl bg-slate-50 p-3.5">
                                <dt class="text-xs text-slate-600">Business type</dt>
                                <dd class="mt-1 font-semibold text-slate-950">{{ $kind }}</dd>
                            </div>
                            @if ($supplier->yearEstablished !== null)
                                <div class="rounded-2xl bg-slate-50 p-3.5">
                                    <dt class="text-xs text-slate-600">Established</dt>
                                    <dd class="mt-1 font-semibold text-slate-950">{{ $supplier->yearEstablished }}</dd>
                                </div>
                            @endif
                            @if ($supplier->countryCode)
                                <div class="rounded-2xl bg-slate-50 p-3.5">
                                    <dt class="text-xs text-slate-600">Based in</dt>
                                    <dd class="mt-1 font-semibold text-slate-950">{{ Formats::country($supplier->countryCode) }}</dd>
                                </div>
                            @endif
                            <div class="rounded-2xl bg-slate-50 p-3.5">
                                <dt class="text-xs text-slate-600">Published products</dt>
                                <dd class="mt-1 font-semibold text-slate-950">{{ Formats::number($supplier->productCount) }}</dd>
                            </div>
                        </dl>
                        @if ($capabilities !== [])
                            <h3 class="mt-6 text-sm font-semibold text-slate-950">Sourcing capabilities</h3>
                            <ul class="mt-2.5 space-y-2 text-sm text-slate-700">
                                @foreach ($capabilities as $capability)
                                    <li class="flex items-start gap-2">
                                        @svg('heroicon-o-check-circle', 'size-5 shrink-0 text-brand-700', ['aria-hidden' => 'true'])
                                        {{ $capability->getLabel() }}
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                        @if ($certifications !== [])
                            <h3 class="mt-6 text-sm font-semibold text-slate-950">Listed product certifications</h3>
                            <ul class="mt-2.5 flex flex-wrap gap-2">
                                @foreach ($certifications as $certification)
                                    <li class="inline-flex items-center gap-1.5 rounded-full bg-brand-50 px-3 py-1 text-xs font-semibold text-brand-800 ring-1 ring-brand-200">
                                        @svg('heroicon-s-shield-check', 'size-3.5', ['aria-hidden' => 'true'])
                                        {{ $certification }}
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                        @if ($categories !== [])
                            <h3 class="mt-6 text-sm font-semibold text-slate-950">Product categories</h3>
                            <ul class="mt-2.5 flex flex-wrap gap-2">
                                @foreach ($categories as $category)
                                    <li><a href="{{ route('storefront.products.index', ['supplier' => $supplier->slug, 'category' => $category->slug]) }}" class="inline-flex min-h-9 items-center rounded-full border border-slate-300 px-3.5 text-xs font-semibold text-slate-700 transition hover:border-brand-700 hover:bg-brand-50 hover:text-brand-800" wire:navigate.hover>{{ $category->name }}</a></li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                </section>

                <aside aria-label="Request a quote" class="relative isolate overflow-hidden rounded-3xl bg-[#071524] p-6 text-white shadow-xl shadow-slate-900/20 sm:p-7">
                    <div aria-hidden="true" class="pbanner-orb pbanner-orb-a"></div>
                    <p class="text-lg font-bold tracking-tight">Ready to source from {{ $supplier->name }}?</p>
                    <p class="mt-2 text-sm leading-relaxed text-slate-200">XPORTE handles your inquiry and confirms pricing, quantities and lead times with the supplier.</p>
                    <a href="{{ route('storefront.quote') }}" data-quote-trigger class="mt-5 inline-flex min-h-12 items-center gap-2 rounded-full bg-gradient-to-br from-brand-500 to-brand-700 px-6 text-sm font-semibold text-white shadow-lg shadow-black/30 transition hover:from-brand-600 hover:to-brand-800">
                        Request a quote
                        @svg('heroicon-o-arrow-up-right', 'size-4', ['aria-hidden' => 'true'])
                    </a>
                </aside>
            </div>
        </div>
    </div>

    <div class="border-t border-slate-200 bg-slate-50">
        <section id="supplier-products" aria-labelledby="supplier-products-title" class="mx-auto min-w-0 max-w-7xl scroll-mt-28 px-4 py-10 sm:px-6 lg:px-8 lg:py-14">
            <div class="mb-6 flex flex-wrap items-end justify-between gap-3">
                <div>
                    <p class="inline-flex items-center gap-2 text-xs font-bold tracking-[0.2em] text-brand-700 uppercase">
                        <span class="h-px w-8 bg-brand-500" aria-hidden="true"></span>
                        The collection
                    </p>
                    <h2 id="supplier-products-title" class="mt-1 text-2xl font-bold tracking-tight text-slate-950 sm:text-3xl">Products from {{ $supplier->name }}</h2>
                    @if ($showPrices && $products->isNotEmpty())
                        <p class="mt-1 text-xs text-slate-600">Indicative prices per unit, excluding GST</p>
                    @endif
                </div>
                @if ($products->total() > 1)
                    <a href="{{ route('storefront.products.index', ['supplier' => $supplier->slug]) }}" class="inline-flex min-h-11 items-center gap-2 rounded-full border border-slate-300 bg-white px-5 text-sm font-semibold text-slate-800 transition hover:border-brand-700 hover:text-brand-800" wire:navigate.hover>
                        Filter these products
                        @svg('heroicon-o-adjustments-horizontal', 'size-4 shrink-0', ['aria-hidden' => 'true'])
                    </a>
                @endif
            </div>

            @if ($products->isEmpty())
                <div class="grid min-h-48 place-items-center rounded-3xl border border-slate-200 bg-white px-5 py-10 text-center">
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

@php
    /** @var \App\Domain\Catalog\PublicProductData $product */
    $showPrices ??= true;
@endphp

<x-layouts::app :title="$product->name">
    @isset($previewBanner)
        <x-slot:meta>
            <meta name="robots" content="noindex,nofollow">
        </x-slot:meta>

        <div class="sticky top-0 z-40 border-b border-amber-300 bg-amber-50/95 backdrop-blur">
            <div class="mx-auto flex max-w-7xl items-center justify-between gap-4 px-4 py-2.5 text-sm text-amber-950 sm:px-6 lg:px-8">
                <div class="flex items-center gap-2 font-medium">
                    <span class="inline-block h-2 w-2 rounded-full bg-amber-600"></span>
                    <span>{{ $previewBanner }}</span>
                </div>
                <span class="text-xs text-amber-800">Private preview · Not visible in the public catalogue</span>
            </div>
        </div>
    @endisset

    <article class="mx-auto max-w-7xl px-4 py-10 sm:px-6 lg:px-8">
        @if ($product->category)
            <nav aria-label="Breadcrumb" class="mb-6 text-sm text-slate-500">
                <ol class="flex flex-wrap items-center gap-2">
                    <li><a href="{{ route('home') }}" class="hover:text-slate-800">Home</a></li>
                    <li>/</li>
                    <li class="text-slate-700">{{ $product->category->name }}</li>
                </ol>
            </nav>
        @endif

        <div class="grid gap-10 lg:grid-cols-12">
            <div class="space-y-4 lg:col-span-6">
                @if ($product->images !== [])
                    @php $primary = $product->images[0]; @endphp
                    <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white">
                        <img
                            src="{{ $primary['url'] }}"
                            alt="{{ $primary['alt'] }}"
                            class="aspect-[4/3] w-full object-cover"
                        >
                    </div>
                    @if (count($product->images) > 1)
                        <div class="grid grid-cols-4 gap-3">
                            @foreach ($product->images as $image)
                                <div class="overflow-hidden rounded-xl border border-slate-200 bg-white">
                                    <img
                                        src="{{ $image['url'] }}"
                                        alt="{{ $image['alt'] }}"
                                        class="aspect-square w-full object-cover"
                                    >
                                </div>
                            @endforeach
                        </div>
                    @endif
                @else
                    <div class="flex aspect-[4/3] items-center justify-center rounded-2xl border border-dashed border-slate-300 bg-slate-100 text-sm text-slate-500">
                        No approved product images yet
                    </div>
                @endif
            </div>

            <div class="space-y-6 lg:col-span-6">
                <div class="space-y-3">
                    <div class="flex flex-wrap items-center gap-2">
                        @if ($product->isFeatured)
                            <span class="rounded-full bg-brand-50 px-3 py-1 text-xs font-semibold text-brand-700">Featured</span>
                        @endif
                        @if ($product->isVerifiedSupplier)
                            <span class="rounded-full bg-emerald-50 px-3 py-1 text-xs font-semibold text-emerald-700">Verified supplier</span>
                        @endif
                        <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-medium text-slate-700">Origin: {{ $product->countryOfOrigin }}</span>
                    </div>

                    <h1 class="text-3xl font-semibold tracking-tight text-slate-900">{{ $product->name }}</h1>

                    @if ($product->shortDescription)
                        <p class="text-base text-slate-600">{{ $product->shortDescription }}</p>
                    @endif
                </div>

                <dl class="grid grid-cols-2 gap-4 rounded-xl border border-slate-200 bg-white p-4 sm:grid-cols-3">
                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Price range</dt>
                        <dd class="mt-1 text-base font-semibold text-slate-900">
                            @if (! $showPrices)
                                Price on request
                            @elseif ($product->priceMin !== null && $product->priceMax !== null && $product->priceMin !== $product->priceMax)
                                {{ $product->priceMin }} – {{ $product->priceMax }} / {{ $product->unit }}
                            @elseif ($product->priceMin !== null)
                                {{ $product->priceMin }} / {{ $product->unit }}
                            @else
                                On quotation
                            @endif
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Min. order</dt>
                        <dd class="mt-1 text-base font-semibold text-slate-900">
                            {{ $product->minMoq !== null ? number_format($product->minMoq).' '.$product->unit : 'On request' }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Lead time</dt>
                        <dd class="mt-1 text-base font-semibold text-slate-900">
                            {{ $product->minLeadTimeDays !== null ? $product->minLeadTimeDays.'+ days' : 'On request' }}
                        </dd>
                    </div>
                </dl>

                @if ($product->offerings !== [])
                    <div class="space-y-4">
                        <h2 class="text-sm font-semibold uppercase tracking-wide text-slate-500">Ordering options</h2>
                        @foreach ($product->offerings as $offering)
                            <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <h3 class="text-base font-semibold text-slate-900">{{ $offering->type->getLabel() }}</h3>
                                    @if ($offering->stockStatus)
                                        <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-medium text-slate-700">
                                            {{ $offering->stockStatus->getLabel() }}
                                            @if ($offering->availableQuantity !== null)
                                                · {{ number_format($offering->availableQuantity) }} available
                                            @elseif ($offering->remainingCapacity !== null)
                                                · {{ number_format($offering->remainingCapacity) }} capacity left
                                            @elseif ($offering->monthlyCapacity !== null)
                                                · {{ number_format($offering->monthlyCapacity) }}/mo
                                            @endif
                                        </span>
                                    @endif
                                </div>

                                <dl class="mt-3 grid grid-cols-2 gap-3 text-sm sm:grid-cols-3">
                                    <div>
                                        <dt class="text-slate-500">MOQ</dt>
                                        <dd class="font-medium text-slate-900">{{ number_format($offering->moq) }} {{ $product->unit }}</dd>
                                    </div>
                                    @if ($offering->leadTimeMinDays !== null)
                                        <div>
                                            <dt class="text-slate-500">Lead time</dt>
                                            <dd class="font-medium text-slate-900">
                                                {{ $offering->leadTimeMinDays }}{{ $offering->leadTimeMaxDays ? '–'.$offering->leadTimeMaxDays : '' }} days
                                            </dd>
                                        </div>
                                    @endif
                                    @if ($offering->sampleAvailable)
                                        <div>
                                            <dt class="text-slate-500">Sample</dt>
                                            <dd class="font-medium text-slate-900">
                                                {{ $showPrices && $offering->samplePrice !== null ? $offering->samplePrice : 'Available' }}
                                            </dd>
                                        </div>
                                    @endif
                                </dl>

                                @if ($showPrices && $offering->priceTiers !== [])
                                    <table class="mt-4 w-full text-left text-sm">
                                        <thead class="border-b border-slate-200 text-xs uppercase text-slate-500">
                                            <tr>
                                                <th class="py-1.5">Quantity</th>
                                                <th class="py-1.5 text-right">Unit price</th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-slate-100">
                                            @foreach ($offering->priceTiers as $tier)
                                                <tr>
                                                    <td class="py-1.5 text-slate-700">
                                                        {{ number_format($tier['min_qty']) }}{{ $tier['max_qty'] ? ' – '.number_format($tier['max_qty']) : '+' }} {{ $product->unit }}
                                                    </td>
                                                    <td class="py-1.5 text-right font-medium text-slate-900">{{ $tier['unit_price'] }}</td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                @endif

                                @if ($offering->customizations !== [])
                                    <div class="mt-4 border-t border-slate-100 pt-3">
                                        <p class="text-xs font-medium uppercase text-slate-500">Customizations</p>
                                        <ul class="mt-1.5 space-y-1 text-sm text-slate-700">
                                            @foreach ($offering->customizations as $custom)
                                                <li>
                                                    <span class="font-medium">{{ ucwords(str_replace('_', ' ', (string) ($custom['kind'] ?? ''))) }}</span>
                                                    @if (! empty($custom['description']))
                                                        — {{ $custom['description'] }}
                                                    @endif
                                                    @if ($showPrices && ! empty($custom['extra_charge']))
                                                        (+{{ $custom['extra_charge'] }})
                                                    @endif
                                                </li>
                                            @endforeach
                                        </ul>
                                    </div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endif

                @if ($product->vendor)
                    <div class="rounded-xl border border-slate-200 bg-white p-5">
                        <div class="flex items-center gap-3">
                            @if ($product->vendor->logoUrl)
                                <img src="{{ $product->vendor->logoUrl }}" alt="{{ $product->vendor->name }}" class="h-12 w-12 rounded-lg border border-slate-200 object-cover">
                            @endif
                            <div>
                                <div class="flex items-center gap-2">
                                    <h2 class="text-base font-semibold text-slate-900">{{ $product->vendor->name }}</h2>
                                    @if ($product->vendor->isVerified)
                                        <span class="rounded bg-emerald-50 px-2 py-0.5 text-xs font-medium text-emerald-700">Verified</span>
                                    @endif
                                </div>
                                <p class="text-xs text-slate-500">
                                    {{ $product->vendor->businessType?->getLabel() ?? 'Supplier' }}
                                    @if ($product->vendor->yearsInBusiness !== null)
                                        · {{ $product->vendor->yearsInBusiness }} yrs in business
                                    @endif
                                </p>
                            </div>
                        </div>
                        @if ($product->vendor->description)
                            <p class="mt-3 text-sm text-slate-600">{{ $product->vendor->description }}</p>
                        @endif
                    </div>
                @endif
            </div>
        </div>

        <div class="mt-12 grid gap-8 lg:grid-cols-12">
            <div class="space-y-8 lg:col-span-8">
                @if ($product->descriptionHtml)
                    <section class="rounded-2xl border border-slate-200 bg-white p-6">
                        <h2 class="text-lg font-semibold text-slate-900">Product description</h2>
                        <div class="prose prose-slate mt-3 max-w-none text-sm">
                            {!! $product->descriptionHtml !!}
                        </div>
                    </section>
                @endif

                @if ($product->specifications !== [])
                    <section class="rounded-2xl border border-slate-200 bg-white p-6">
                        <h2 class="text-lg font-semibold text-slate-900">Specifications</h2>
                        <dl class="mt-4 divide-y divide-slate-100">
                            @foreach ($product->specifications as $spec)
                                <div class="grid grid-cols-3 gap-4 py-2 text-sm">
                                    <dt class="font-medium text-slate-600">{{ $spec['label'] }}</dt>
                                    <dd class="col-span-2 text-slate-900">{{ $spec['value'] }}</dd>
                                </div>
                            @endforeach
                        </dl>
                    </section>
                @endif

                @if ($product->youtubeVideoId)
                    <section class="rounded-2xl border border-slate-200 bg-white p-6">
                        <h2 class="mb-4 text-lg font-semibold text-slate-900">Product video</h2>
                        <div class="aspect-video overflow-hidden rounded-xl bg-slate-900">
                            <iframe
                                class="h-full w-full"
                                src="https://www.youtube-nocookie.com/embed/{{ $product->youtubeVideoId }}?rel=0"
                                title="{{ $product->name }} video"
                                loading="lazy"
                                allowfullscreen
                            ></iframe>
                        </div>
                    </section>
                @endif
            </div>

            <aside class="space-y-6 lg:col-span-4">
                @if ($product->variants !== [])
                    <div class="rounded-2xl border border-slate-200 bg-white p-6">
                        <h2 class="text-base font-semibold text-slate-900">Available options</h2>
                        <dl class="mt-3 space-y-3 text-sm">
                            @foreach ($product->variants as $variant)
                                <div>
                                    <dt class="font-medium text-slate-700">{{ $variant['label'] }}</dt>
                                    <dd class="mt-1 flex flex-wrap gap-1.5">
                                        @foreach ($variant['options'] as $option)
                                            <span class="rounded bg-slate-100 px-2 py-0.5 text-xs text-slate-700">{{ $option }}</span>
                                        @endforeach
                                    </dd>
                                </div>
                            @endforeach
                        </dl>
                    </div>
                @endif

                @if ($product->packagingDetails || $product->certifications !== [])
                    <div class="rounded-2xl border border-slate-200 bg-white p-6 text-sm">
                        @if ($product->packagingDetails)
                            <h2 class="text-base font-semibold text-slate-900">Packaging</h2>
                            <p class="mt-2 text-slate-600">{{ $product->packagingDetails }}</p>
                        @endif
                        @if ($product->certifications !== [])
                            <h3 class="mt-4 text-xs font-semibold uppercase tracking-wide text-slate-500">Certifications</h3>
                            <div class="mt-2 flex flex-wrap gap-1.5">
                                @foreach ($product->certifications as $cert)
                                    <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs text-slate-700">{{ $cert }}</span>
                                @endforeach
                            </div>
                        @endif
                    </div>
                @endif
            </aside>
        </div>
    </article>
</x-layouts::app>

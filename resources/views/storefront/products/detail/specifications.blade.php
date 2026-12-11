<div class="mt-8 grid gap-4 lg:mt-12 lg:grid-cols-[minmax(0,1.05fr)_minmax(0,0.95fr)] lg:items-start lg:gap-10">
    <section aria-labelledby="information-title" class="min-w-0 rounded-3xl border border-slate-200 bg-white p-5 shadow-sm sm:p-7">
        <h2 id="information-title" class="text-xl font-bold tracking-tight text-slate-950">Product details</h2>

        @if ($product->descriptionHtml)
            <div class="mt-3 space-y-3 text-sm leading-relaxed text-slate-700 [&_a]:text-brand-700 [&_a]:underline [&_h2]:font-bold [&_h3]:font-bold [&_li]:ml-5 [&_ol]:list-decimal [&_ul]:list-disc">
                {!! $product->descriptionHtml !!}
            </div>
        @endif

        <dl class="mt-5 divide-y divide-slate-100 overflow-hidden rounded-2xl ring-1 ring-slate-200 text-sm">
            @foreach ([['label' => 'Country of origin', 'value' => \Locale::getDisplayRegion('und_'.$product->countryOfOrigin, 'en') ?: $product->countryOfOrigin], ...$product->specifications] as $spec)
                <div class="grid grid-cols-2 gap-3 px-4 py-3 odd:bg-slate-50">
                    <dt class="break-words text-slate-600">{{ $spec['label'] }}</dt>
                    <dd class="font-medium break-words text-slate-950">{{ $spec['value'] }}</dd>
                </div>
            @endforeach
        </dl>

        @if ($product->variants !== [])
            <h3 class="mt-6 text-sm font-bold text-slate-950">Available options</h3>
            <dl class="mt-2 space-y-3 text-sm">
                @foreach ($product->variants as $variant)
                    <div>
                        <dt class="font-medium text-slate-700">{{ $variant['label'] }}</dt>
                        <dd class="mt-1 flex flex-wrap gap-1.5">
                            @foreach ($variant['options'] as $option)
                                <span class="rounded-full bg-white px-3 py-1 text-xs font-medium text-slate-700 ring-1 ring-slate-300">{{ $option }}</span>
                            @endforeach
                        </dd>
                    </div>
                @endforeach
            </dl>
        @endif
    </section>

    <div class="min-w-0 space-y-4">
        @if ($product->packagingDetails !== null || $product->certifications !== [])
            <section class="space-y-5 rounded-3xl border border-slate-200 bg-white p-5 text-sm shadow-sm sm:p-7">
                @if ($product->packagingDetails !== null)
                    <div>
                        <h2 class="font-bold text-slate-950">Packaging</h2>
                        <p class="mt-2 leading-relaxed text-slate-700">{{ $product->packagingDetails }}</p>
                    </div>
                @endif
                @if ($product->certifications !== [])
                    <div>
                        <h2 class="font-bold text-slate-950">Certifications</h2>
                        <ul class="mt-2 flex flex-wrap gap-2">
                            @foreach ($product->certifications as $certificate)
                                <li class="inline-flex items-center gap-1.5 rounded-full bg-brand-50 px-3 py-1 text-xs font-semibold text-brand-800 ring-1 ring-brand-200">@svg('heroicon-s-shield-check', 'size-3.5', ['aria-hidden' => 'true']){{ $certificate }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </section>
        @endif

        @foreach (array_unique(array_filter(['Product video' => $product->youtubeVideoId, 'Supplier video' => $supplier?->youtubeVideoId])) as $label => $video)
            <section class="rounded-3xl border border-slate-200 bg-white p-5 shadow-sm sm:p-7">
                <h2 class="mb-4 font-bold text-slate-950">{{ $label }}</h2>
                <iframe
                    src="https://www.youtube-nocookie.com/embed/{{ $video }}?rel=0"
                    title="{{ $label === 'Product video' ? $product->name : $supplier->name }} video"
                    class="aspect-video w-full rounded-2xl bg-slate-950"
                    loading="lazy"
                    referrerpolicy="strict-origin-when-cross-origin"
                    allowfullscreen
                ></iframe>
            </section>
        @endforeach
    </div>
</div>

<div class="mt-8 grid gap-4 lg:mt-12 lg:grid-cols-[minmax(0,1.05fr)_minmax(0,0.95fr)] lg:items-start lg:gap-10">
    <section aria-labelledby="information-title" class="min-w-0 rounded-2xl border border-slate-200 bg-white p-4 sm:p-6">
        <h2 id="information-title" class="text-lg font-bold text-slate-950">Product details</h2>

        @if ($product->descriptionHtml)
            <div class="mt-3 space-y-3 text-sm leading-relaxed text-slate-700 [&_a]:text-brand-700 [&_a]:underline [&_h2]:font-bold [&_h3]:font-bold [&_li]:ml-5 [&_ol]:list-decimal [&_ul]:list-disc">
                {!! $product->descriptionHtml !!}
            </div>
        @endif

        <dl class="mt-4 divide-y divide-slate-100 rounded-xl bg-slate-50 px-3 text-sm sm:px-4">
            @foreach ([['label' => 'Country of origin', 'value' => \Locale::getDisplayRegion('und_'.$product->countryOfOrigin, 'en') ?: $product->countryOfOrigin], ...$product->specifications] as $spec)
                <div class="grid grid-cols-2 gap-3 py-3">
                    <dt class="break-words text-slate-600">{{ $spec['label'] }}</dt>
                    <dd class="font-medium break-words text-slate-950">{{ $spec['value'] }}</dd>
                </div>
            @endforeach
        </dl>

        @if ($product->variants !== [])
            <h3 class="mt-5 text-sm font-bold text-slate-950">Available options</h3>
            <dl class="mt-2 space-y-3 text-sm">
                @foreach ($product->variants as $variant)
                    <div>
                        <dt class="font-medium text-slate-700">{{ $variant['label'] }}</dt>
                        <dd class="mt-1 flex flex-wrap gap-1.5">
                            @foreach ($variant['options'] as $option)
                                <span class="rounded-lg bg-slate-100 px-2.5 py-1 text-xs text-slate-700">{{ $option }}</span>
                            @endforeach
                        </dd>
                    </div>
                @endforeach
            </dl>
        @endif
    </section>

    <div class="min-w-0 space-y-4">
        @if ($product->packagingDetails !== null || $product->certifications !== [])
            <section class="space-y-4 rounded-2xl border border-slate-200 bg-white p-4 text-sm sm:p-6">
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
                                <li class="rounded-full bg-slate-100 px-3 py-1 text-xs text-slate-700">{{ $certificate }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </section>
        @endif

        @foreach (array_unique(array_filter(['Product video' => $product->youtubeVideoId, 'Supplier video' => $supplier?->youtubeVideoId])) as $label => $video)
            <section class="rounded-2xl border border-slate-200 bg-white p-4 sm:p-6">
                <h2 class="mb-3 font-bold text-slate-950">{{ $label }}</h2>
                <iframe
                    src="https://www.youtube-nocookie.com/embed/{{ $video }}?rel=0"
                    title="{{ $label === 'Product video' ? $product->name : $supplier->name }} video"
                    class="aspect-video w-full rounded-xl bg-slate-950"
                    loading="lazy"
                    referrerpolicy="strict-origin-when-cross-origin"
                    allowfullscreen
                ></iframe>
            </section>
        @endforeach
    </div>
</div>

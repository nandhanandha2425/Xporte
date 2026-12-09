@php
    /** @var \Illuminate\Support\Carbon|null $updatedAt */
    $breadcrumbs = [['Home', route('home')], [$title, null]];
@endphp

<x-layouts::app :title="$seoTitle">
    <x-slot:meta>
        <x-storefront.seo :title="$seoTitle" :description="$description" :canonical="$canonical" :breadcrumbs="$breadcrumbs" />
    </x-slot:meta>

    <div class="border-b border-slate-200 bg-white">
        <div class="mx-auto max-w-7xl px-4 py-6 sm:px-6 sm:py-8 lg:px-8">
            <x-storefront.breadcrumbs :items="$breadcrumbs" class="mb-4" />
            <h1 class="text-3xl font-bold tracking-tight break-words text-slate-950 sm:text-4xl">{{ $title }}</h1>
            @if ($updatedAt !== null)
                <p class="mt-2 text-sm text-slate-600">Last updated <time datetime="{{ $updatedAt->toDateString() }}">{{ \App\Support\Storefront\Formats::date($updatedAt) }}</time></p>
            @endif
        </div>
    </div>

    <div class="mx-auto grid max-w-7xl gap-6 px-4 py-6 sm:px-6 sm:py-10 lg:grid-cols-[minmax(0,1fr)_16rem] lg:gap-10 lg:px-8">
        <article class="storefront-prose min-w-0 rounded-2xl border border-slate-200 bg-white p-5 sm:p-8">
            {!! $body !!}
        </article>
        <x-storefront.info-links class="lg:self-start" />
    </div>
</x-layouts::app>

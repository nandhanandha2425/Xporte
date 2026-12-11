@php
    use App\Support\Storefront\Formats;

    $supplier = $card['supplier'];
    $summary = $card['summary'];
    $cover = isset($supplier->showroomImages[0]) ? ['url' => $supplier->showroomImages[0]] : ($summary['cover'] ?? null);
    $kind = $supplier->businessType?->getLabel() ?? 'Supplier';
    $profile = route('storefront.suppliers.show', ['slug' => $supplier->slug]);
    $hasVideo = $supplier->videoUrl !== null || $supplier->youtubeVideoId !== null;
@endphp

<article class="group/card flex h-full flex-col overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-sm transition duration-300 hover:-translate-y-0.5 hover:border-slate-300 hover:shadow-xl hover:shadow-slate-900/10 lg:min-h-60 lg:flex-row">
    <div class="relative order-first aspect-[16/10] shrink-0 overflow-hidden bg-linear-to-br from-slate-800 to-slate-950 lg:order-last lg:aspect-auto lg:w-[38%]">
        @if ($cover)
            <img src="{{ $cover['url'] }}" alt="" loading="lazy" decoding="async" width="{{ $cover['width'] ?? 640 }}" height="{{ $cover['height'] ?? 400 }}" class="absolute inset-0 h-full w-full object-cover transition duration-700 group-hover/card:scale-105">
        @else
            <div class="absolute inset-0 grid place-items-center text-slate-300">
                @svg('heroicon-o-building-storefront', 'size-12', ['aria-hidden' => 'true'])
            </div>
        @endif
        <div class="pointer-events-none absolute inset-0 bg-gradient-to-t from-slate-950/60 via-transparent to-transparent lg:bg-gradient-to-r lg:from-white/10 lg:via-transparent lg:to-slate-950/20" aria-hidden="true"></div>
        @if ($hasVideo)
            <div data-card-video="{{ $supplier->youtubeVideoId }}" data-card-video-file="{{ $supplier->videoUrl }}" aria-hidden="true" class="pointer-events-none absolute inset-0 overflow-hidden"></div>
            <div class="pointer-events-none absolute inset-x-0 bottom-0 h-24 bg-linear-to-t from-slate-950/80 to-transparent" aria-hidden="true"></div>
            <button type="button" data-supplier-video="{{ $supplier->youtubeVideoId }}" data-supplier-video-file="{{ $supplier->videoUrl }}" data-video-title="{{ $supplier->name }} showroom tour" aria-haspopup="dialog" class="absolute right-3 bottom-3 inline-flex min-h-11 cursor-pointer items-center gap-2 rounded-full bg-white/95 px-4 text-sm font-semibold text-slate-950 shadow-lg shadow-black/30 backdrop-blur transition hover:bg-white">
                <span class="grid size-6 place-items-center rounded-full bg-brand-700 text-white">@svg('heroicon-s-play', 'size-3', ['aria-hidden' => 'true'])</span>
                <span>Play tour<span class="sr-only"> of {{ $supplier->name }}</span></span>
            </button>
        @endif
    </div>
    <div class="flex min-w-0 flex-1 flex-col p-5 sm:p-6">
        <div class="flex items-start gap-4">
            @if ($supplier->logoUrl !== null)
                <img src="{{ $supplier->logoUrl }}" alt="" width="56" height="56" loading="lazy" decoding="async" class="size-14 shrink-0 rounded-2xl border border-slate-200 bg-white object-contain p-1 shadow-sm">
            @else
                <span aria-hidden="true" class="grid size-14 shrink-0 place-items-center rounded-2xl bg-gradient-to-br from-brand-500 to-brand-800 text-xl font-bold text-white shadow-sm">{{ Str::upper(Str::substr($supplier->name, 0, 1)) }}</span>
            @endif
            <div class="min-w-0">
                <h3 class="break-words text-xl font-bold leading-tight tracking-tight text-slate-950">
                    <a href="{{ $profile }}" class="hover:text-brand-800 hover:underline" wire:navigate.hover>{{ $supplier->name }}</a>
                </h3>
                <p class="mt-2 flex flex-wrap items-center gap-1.5 text-xs font-semibold text-slate-700">
                    @if ($supplier->isVerified)
                        <span class="inline-flex items-center gap-1 rounded-full bg-brand-100 px-2.5 py-1 text-brand-800">
                            @svg('heroicon-s-check-badge', 'size-4', ['aria-hidden' => 'true'])
                            Verified
                        </span>
                    @endif
                    <span class="rounded-full bg-slate-100 px-2.5 py-1">{{ $kind }}</span>
                    @if ($supplier->countryCode)
                        <span class="rounded-full bg-slate-100 px-2.5 py-1"><span aria-hidden="true">{{ Formats::flag($supplier->countryCode) }}</span> {{ Formats::country($supplier->countryCode) }}</span>
                    @endif
                    @if ($supplier->yearsInBusiness !== null)
                        <span class="rounded-full bg-slate-100 px-2.5 py-1">{{ $supplier->yearsInBusiness }} {{ Str::plural('year', $supplier->yearsInBusiness) }} in business</span>
                    @endif
                </p>
            </div>
        </div>
        <dl class="mt-5 grid grid-cols-3 gap-2 text-xs sm:gap-3">
            <div class="rounded-2xl bg-slate-50 px-3 py-2.5">
                <dt class="text-slate-600">Listed products</dt>
                <dd class="mt-0.5 text-sm font-bold text-slate-950">{{ Formats::number($supplier->productCount) }}</dd>
            </div>
            @if ($summary !== null && $summary['moq'] !== null)
                <div class="rounded-2xl bg-slate-50 px-3 py-2.5">
                    <dt class="text-slate-600">Minimum order from</dt>
                    <dd class="mt-0.5 text-sm font-bold text-slate-950">{{ Formats::quantity($summary['moq'], $summary['unit']) }}</dd>
                </div>
            @endif
            @if ($summary !== null && $summary['lead'] !== null)
                <div class="rounded-2xl bg-slate-50 px-3 py-2.5">
                    <dt class="text-slate-600">Lead time from</dt>
                    <dd class="mt-0.5 text-sm font-bold text-slate-950">{{ $summary['lead'] }} {{ Str::plural('day', $summary['lead']) }}</dd>
                </div>
            @endif
        </dl>
        @if ($summary !== null && $summary['products'] !== [])
            <p class="mt-4 line-clamp-2 text-sm leading-6 text-slate-700">{{ implode(' · ', $summary['products']) }}</p>
        @elseif ($supplier->description)
            <p class="mt-4 line-clamp-2 text-sm leading-6 text-slate-700">{{ $supplier->description }}</p>
        @endif
        @if ($summary !== null && $summary['certifications'] !== [])
            <ul aria-label="Listed product certifications" class="mt-3 flex flex-wrap gap-1.5">
                @foreach ($summary['certifications'] as $certification)
                    <li class="inline-flex items-center gap-1 rounded-full bg-brand-50 px-2.5 py-1 text-xs font-semibold text-brand-800 ring-1 ring-brand-200">
                        @svg('heroicon-s-shield-check', 'size-3.5', ['aria-hidden' => 'true'])
                        {{ $certification }}
                    </li>
                @endforeach
            </ul>
        @endif
        <div class="mt-auto flex flex-wrap gap-2 pt-5">
            <a href="{{ $profile }}" class="inline-flex min-h-11 items-center gap-2 rounded-full border border-slate-300 px-5 text-sm font-semibold text-slate-950 transition hover:border-brand-700 hover:text-brand-800" wire:navigate.hover>
                View products
                @svg('heroicon-o-arrow-right', 'size-4 shrink-0', ['aria-hidden' => 'true'])
            </a>
            <a href="{{ route('home', ['supplier' => $supplier->slug]) }}#inquiry" class="inline-flex min-h-11 items-center rounded-full bg-gradient-to-br from-brand-500 to-brand-700 px-5 text-sm font-semibold text-white shadow-md shadow-brand-700/30 transition hover:from-brand-600 hover:to-brand-800">Send inquiry<span class="sr-only"> about {{ $supplier->name }}</span></a>
        </div>
    </div>
</article>

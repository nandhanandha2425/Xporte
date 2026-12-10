@php
    use App\Support\Storefront\Formats;

    $supplier = $card['supplier'];
    $summary = $card['summary'];
    $cover = isset($supplier->showroomImages[0]) ? ['url' => $supplier->showroomImages[0]] : ($summary['cover'] ?? null);
    $kind = $supplier->businessType?->getLabel() ?? 'Supplier';
    $profile = route('storefront.suppliers.show', ['slug' => $supplier->slug]);
    $hasVideo = $supplier->videoUrl !== null || $supplier->youtubeVideoId !== null;
@endphp

<article class="flex h-full flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm lg:min-h-56 lg:flex-row">
    <div class="relative order-first aspect-[16/10] shrink-0 overflow-hidden bg-linear-to-br from-slate-800 to-slate-950 lg:order-last lg:aspect-auto lg:w-[37%]">
        @if ($cover)
            <img src="{{ $cover['url'] }}" alt="" loading="lazy" decoding="async" width="{{ $cover['width'] ?? 640 }}" height="{{ $cover['height'] ?? 400 }}" class="absolute inset-0 h-full w-full object-cover">
        @else
            <div class="absolute inset-0 grid place-items-center text-slate-300">
                @svg('heroicon-o-building-storefront', 'size-12', ['aria-hidden' => 'true'])
            </div>
        @endif
        @if ($hasVideo)
            <div data-card-video="{{ $supplier->youtubeVideoId }}" data-card-video-file="{{ $supplier->videoUrl }}" aria-hidden="true" class="pointer-events-none absolute inset-0 overflow-hidden"></div>
            <div class="pointer-events-none absolute inset-x-0 bottom-0 h-24 bg-linear-to-t from-slate-950/80 to-transparent" aria-hidden="true"></div>
            <button type="button" data-supplier-video="{{ $supplier->youtubeVideoId }}" data-supplier-video-file="{{ $supplier->videoUrl }}" data-video-title="{{ $supplier->name }} showroom tour" aria-haspopup="dialog" class="absolute right-3 bottom-3 inline-flex min-h-11 cursor-pointer items-center gap-2 rounded-lg bg-white px-3 text-sm font-semibold text-slate-950 hover:bg-slate-100">
                @svg('heroicon-s-play', 'size-4', ['aria-hidden' => 'true'])
                <span>Play tour<span class="sr-only"> of {{ $supplier->name }}</span></span>
            </button>
        @endif
    </div>
    <div class="flex min-w-0 flex-1 flex-col p-4 sm:p-5">
        <div class="flex items-start gap-3">
            @if ($supplier->logoUrl !== null)
                <img src="{{ $supplier->logoUrl }}" alt="" width="48" height="48" loading="lazy" decoding="async" class="size-12 shrink-0 rounded-lg border border-slate-200 object-contain">
            @endif
            <div class="min-w-0">
                <h3 class="break-words text-lg font-bold leading-tight tracking-tight text-slate-950">
                    <a href="{{ $profile }}" class="hover:text-brand-800 hover:underline" wire:navigate.hover>{{ $supplier->name }}</a>
                </h3>
                <p class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-0.5 text-sm text-slate-700">
                    @if ($supplier->isVerified)
                        <span class="inline-flex items-center gap-1 font-semibold text-brand-800">
                            @svg('heroicon-s-check-badge', 'size-4', ['aria-hidden' => 'true'])
                            Verified
                        </span>
                    @endif
                    <span>{{ $kind }}</span>
                    @if ($supplier->countryCode)
                        <span><span aria-hidden="true">{{ Formats::flag($supplier->countryCode) }}</span> {{ Formats::country($supplier->countryCode) }}</span>
                    @endif
                    @if ($supplier->yearsInBusiness !== null)
                        <span>{{ $supplier->yearsInBusiness }} {{ Str::plural('year', $supplier->yearsInBusiness) }} in business</span>
                    @endif
                </p>
            </div>
        </div>
        <dl class="mt-4 flex flex-wrap gap-x-5 gap-y-2 text-xs text-slate-700">
            <div>
                <dt class="text-slate-600">Listed products</dt>
                <dd class="mt-0.5 font-semibold text-slate-950">{{ Formats::number($supplier->productCount) }}</dd>
            </div>
            @if ($summary !== null && $summary['moq'] !== null)
                <div>
                    <dt class="text-slate-600">Minimum order from</dt>
                    <dd class="mt-0.5 font-semibold text-slate-950">{{ Formats::quantity($summary['moq'], $summary['unit']) }}</dd>
                </div>
            @endif
            @if ($summary !== null && $summary['lead'] !== null)
                <div>
                    <dt class="text-slate-600">Lead time from</dt>
                    <dd class="mt-0.5 font-semibold text-slate-950">{{ $summary['lead'] }} {{ Str::plural('day', $summary['lead']) }}</dd>
                </div>
            @endif
        </dl>
        @if ($summary !== null && $summary['products'] !== [])
            <p class="mt-3 line-clamp-2 text-xs leading-5 text-slate-700">{{ implode(' · ', $summary['products']) }}</p>
        @elseif ($supplier->description)
            <p class="mt-3 line-clamp-2 text-xs leading-5 text-slate-700">{{ $supplier->description }}</p>
        @endif
        @if ($summary !== null && $summary['certifications'] !== [])
            <ul aria-label="Listed product certifications" class="mt-3 flex flex-wrap gap-1.5">
                @foreach ($summary['certifications'] as $certification)
                    <li class="rounded-md bg-brand-50 px-2 py-1 text-xs font-semibold text-brand-800">{{ $certification }}</li>
                @endforeach
            </ul>
        @endif
        <div class="mt-auto flex flex-wrap gap-2 pt-4">
            <a href="{{ $profile }}" class="inline-flex min-h-10 items-center gap-2 rounded-lg border border-slate-300 px-3 text-sm font-semibold text-slate-950 hover:border-brand-700 hover:text-brand-800" wire:navigate.hover>
                View products
                @svg('heroicon-o-arrow-right', 'size-4 shrink-0', ['aria-hidden' => 'true'])
            </a>
            <a href="{{ route('home', ['supplier' => $supplier->slug]) }}#inquiry" class="inline-flex min-h-10 items-center rounded-lg bg-brand-700 px-3 text-sm font-semibold text-white hover:bg-brand-800">Send inquiry<span class="sr-only"> about {{ $supplier->name }}</span></a>
        </div>
    </div>
</article>

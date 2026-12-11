<section aria-labelledby="supplier-title" class="rounded-3xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
    <p id="supplier-title" class="text-xs font-bold tracking-[0.2em] text-brand-700 uppercase">Supplier</p>
    <div class="mt-4 flex items-center gap-4">
        @if ($supplier->logoUrl !== null)
            <img src="{{ $supplier->logoUrl }}" alt="" loading="lazy" class="size-14 shrink-0 rounded-2xl border border-slate-200 bg-white object-contain p-1 shadow-sm">
        @else
            <span aria-hidden="true" class="grid size-14 shrink-0 place-items-center rounded-2xl bg-gradient-to-br from-brand-500 to-brand-800 text-xl font-bold text-white shadow-sm">
                {{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($supplier->name, 0, 1)) }}
            </span>
        @endif
        <div class="min-w-0">
            <h2 class="text-lg font-bold break-words text-slate-950">{{ $supplier->name }}</h2>
            <p class="mt-1.5 flex flex-wrap gap-1.5 text-xs font-semibold text-slate-700">
                <span class="rounded-full bg-slate-100 px-2.5 py-1">{{ $supplier->businessType?->getLabel() ?? 'Supplier' }}</span>
                @if ($supplier->yearsInBusiness !== null)
                    <span class="rounded-full bg-slate-100 px-2.5 py-1">{{ $supplier->yearsInBusiness }} {{ \Illuminate\Support\Str::plural('year', $supplier->yearsInBusiness) }} in business</span>
                @endif
            </p>
        </div>
    </div>
    @if ($supplier->description !== null)
        <p class="mt-4 line-clamp-4 text-sm leading-relaxed text-slate-700">{{ $supplier->description }}</p>
    @endif
    @unless ($isPreview ?? false)
        <a href="{{ route('storefront.suppliers.show', ['slug' => $supplier->slug]) }}" class="mt-4 inline-flex min-h-11 items-center gap-2 rounded-full border border-slate-300 px-5 text-sm font-semibold text-slate-950 transition hover:border-brand-700 hover:text-brand-800" wire:navigate.hover>
            View supplier profile
            @svg('heroicon-o-arrow-right', 'size-4 shrink-0', ['aria-hidden' => 'true'])
        </a>
    @endunless
</section>

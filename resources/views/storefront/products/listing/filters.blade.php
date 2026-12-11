@php
    $control = 'filter-input h-11 w-full rounded-xl border border-slate-200 bg-slate-50 px-3.5 text-sm text-slate-900 placeholder:text-slate-400 focus:border-brand-500 focus:bg-white focus:outline-none lg:h-10';
    $label = 'flex items-center gap-2 text-[0.8rem] font-bold tracking-wide text-slate-800 uppercase';
@endphp

<form method="get" action="{{ $pageUrl() }}" class="space-y-6" @if ($filtersSheet) id="product-filter-form" @endif>
    @foreach (array_intersect_key($filters, array_flip(['q', 'sort'])) as $key => $value)
        <input type="hidden" name="{{ $key }}" value="{{ $value }}">
    @endforeach

    @unless (in_array('category', $fixed, true))
    <div class="space-y-2">
        <label for="{{ $filterId }}-category" class="{{ $label }}">@svg('heroicon-o-squares-2x2', 'size-4 text-brand-600', ['aria-hidden' => 'true'])Category</label>
        <select id="{{ $filterId }}-category" name="category" data-picker data-picker-search="Search categories" class="{{ $control }}">
            <option value="" @selected(! isset($filters['category']))>All categories</option>
            @foreach ($categories as $group)
                <option value="{{ $group['category']->slug }}" @selected(($filters['category'] ?? null) === $group['category']->slug)>{{ $group['category']->name }}</option>
                @foreach ($group['children'] as $child)
                    <option value="{{ $child->slug }}" @selected(($filters['category'] ?? null) === $child->slug)>{{ $group['category']->name }} / {{ $child->name }}</option>
                @endforeach
            @endforeach
        </select>
    </div>
    @endunless

    {{-- The browsed category's own filters (material, fit, season…), set by admins on the category. --}}
    @foreach ($attributeFilters as $attribute)
        @php
            $chosen = array_map('mb_strtolower', array_filter(explode(',', (string) ($filters['a_'.$attribute['key']] ?? ''))));
        @endphp
        {{-- Groups with a chosen option, and the first two, start open; the rest fold away to keep the panel short. --}}
        <details class="group border-t border-slate-100 pt-4" @if ($chosen !== [] || $loop->index < 2) open @endif>
            <summary class="flex min-h-11 cursor-pointer list-none items-center justify-between gap-2 text-sm font-semibold lg:min-h-8 [&::-webkit-details-marker]:hidden">
                <span>{{ $attribute['label'] }}@if ($chosen !== []) <span class="ml-1 rounded-full bg-brand-50 px-1.5 py-0.5 text-xs font-bold text-brand-800">{{ count($chosen) }}</span>@endif</span>
                @svg('heroicon-o-chevron-down', 'size-4 shrink-0 text-slate-500 transition-transform group-open:rotate-180 motion-reduce:transition-none', ['aria-hidden' => 'true'])
            </summary>
            <div class="mt-2 grid max-h-56 overflow-y-auto pr-1 lg:mt-3 lg:gap-2.5">
                @foreach ($attribute['options'] as $option)
                    <label class="flex min-h-11 cursor-pointer items-center gap-2.5 text-sm text-slate-700 lg:min-h-6">
                        <input type="checkbox" name="a_{{ $attribute['key'] }}[]" value="{{ mb_strtolower($option) }}" @checked(in_array(mb_strtolower($option), $chosen, true)) class="size-4 shrink-0 accent-brand-700">
                        {{ $option }}
                    </label>
                @endforeach
            </div>
        </details>
    @endforeach

    @unless (in_array('offering', $fixed, true))
    <fieldset>
        <legend class="{{ $label }} mb-2.5">@svg('heroicon-o-adjustments-horizontal', 'size-4 text-brand-600', ['aria-hidden' => 'true'])Offering type</legend>
        <div class="grid gap-1.5">
            <label class="filter-chip">
                <input type="radio" name="offering" value="" @checked(! isset($filters['offering'])) class="peer sr-only">
                <span>Any</span>
            </label>
            @foreach ($offeringTypes as $offering)
                <label class="filter-chip">
                    <input type="radio" name="offering" value="{{ $offering->value }}" @checked(($filters['offering'] ?? null) === $offering->value) class="peer sr-only">
                    <span>{{ $offering->getLabel() }}</span>
                </label>
            @endforeach
        </div>
    </fieldset>
    @endunless

    @if ($showPrices)
        <fieldset>
            <legend class="{{ $label }} mb-2.5">@svg('heroicon-o-banknotes', 'size-4 text-brand-600', ['aria-hidden' => 'true'])Price per unit (₹)</legend>
            <div class="grid grid-cols-[1fr_auto_1fr] items-center gap-2">
                <div class="relative min-w-0">
                    <label for="{{ $filterId }}-min-price" class="sr-only">Minimum price in rupees</label>
                    <span aria-hidden="true" class="pointer-events-none absolute inset-y-0 left-3 grid place-items-center text-sm font-semibold text-slate-400">₹</span>
                    <input id="{{ $filterId }}-min-price" type="number" name="min_price" min="0" max="999999999999.99" step="0.01" inputmode="decimal" placeholder="Min" value="{{ $filters['min_price'] ?? '' }}" class="{{ $control }} pl-7">
                </div>
                <span aria-hidden="true" class="h-px w-2.5 bg-slate-300"></span>
                <div class="relative min-w-0">
                    <label for="{{ $filterId }}-max-price" class="sr-only">Maximum price in rupees</label>
                    <span aria-hidden="true" class="pointer-events-none absolute inset-y-0 left-3 grid place-items-center text-sm font-semibold text-slate-400">₹</span>
                    <input id="{{ $filterId }}-max-price" type="number" name="max_price" min="0" max="999999999999.99" step="0.01" inputmode="decimal" placeholder="Max" value="{{ $filters['max_price'] ?? '' }}" class="{{ $control }} pl-7">
                </div>
            </div>
        </fieldset>
    @endif

    <div class="space-y-2">
        <label for="{{ $filterId }}-quantity" class="{{ $label }}">@svg('heroicon-o-cube', 'size-4 text-brand-600', ['aria-hidden' => 'true'])Your order quantity</label>
        <input id="{{ $filterId }}-quantity" type="number" name="max_moq" min="1" max="2147483647" step="1" inputmode="numeric" placeholder="Any quantity" value="{{ $filters['max_moq'] ?? '' }}" aria-describedby="{{ $filterId }}-quantity-help" class="{{ $control }}">
        <p id="{{ $filterId }}-quantity-help" class="text-xs leading-5 text-slate-500">Find offerings with a minimum order at or below your quantity.</p>
    </div>

    <div class="space-y-2">
        <label for="{{ $filterId }}-origin" class="{{ $label }}">@svg('heroicon-o-globe-asia-australia', 'size-4 text-brand-600', ['aria-hidden' => 'true'])Country of origin</label>
        <select id="{{ $filterId }}-origin" name="origin" data-picker data-picker-search="Search countries" class="{{ $control }}">
            <option value="" @selected(! isset($filters['origin']))>Any country</option>
            @foreach ($origins as $code => $name)
                <option value="{{ $code }}" @selected(($filters['origin'] ?? null) === $code)>{{ $name }}</option>
            @endforeach
        </select>
    </div>

    @if ($certifications !== [])
        <div class="space-y-2">
            <label for="{{ $filterId }}-cert" class="{{ $label }}">@svg('heroicon-o-check-badge', 'size-4 text-brand-600', ['aria-hidden' => 'true'])Certification</label>
            <select id="{{ $filterId }}-cert" name="cert" data-picker data-picker-search="Search certifications" class="{{ $control }}">
                <option value="" @selected(! isset($filters['cert']))>Any certification</option>
                @foreach ($certifications as $certification)
                    <option value="{{ $certification }}" @selected(($filters['cert'] ?? null) === $certification)>{{ $certification }}</option>
                @endforeach
            </select>
        </div>
    @endif

    <label class="filter-switch flex min-h-12 cursor-pointer items-center gap-2.5 rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-[0.8125rem] font-semibold text-slate-800">
        <span class="flex min-w-0 flex-1 items-center gap-2 leading-tight">@svg('heroicon-s-shield-check', 'size-5 shrink-0 text-brand-600', ['aria-hidden' => 'true'])Verified suppliers only</span>
        <input type="checkbox" name="verified" value="1" @checked(isset($filters['verified'])) class="peer sr-only">
        <span aria-hidden="true" class="filter-switch-track"><span class="filter-switch-thumb"></span></span>
    </label>

    @unless ($filtersSheet)
        <button type="submit" class="filter-apply group inline-flex min-h-11 w-full cursor-pointer items-center justify-center gap-2 rounded-xl bg-gradient-to-br from-[#123a63] to-[#0b2542] px-4 py-2 text-sm font-semibold text-white shadow-lg shadow-[#0b2542]/25 transition hover:-translate-y-0.5 hover:from-brand-500 hover:to-brand-700 hover:shadow-brand-600/30 motion-reduce:transition-none motion-reduce:hover:translate-y-0">
            Apply filters
            @svg('heroicon-o-arrow-right', 'size-4 transition-transform group-hover:translate-x-1 motion-reduce:transition-none', ['aria-hidden' => 'true'])
        </button>
    @endunless
</form>

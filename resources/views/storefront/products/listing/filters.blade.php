@php
    $control = 'h-11 w-full rounded-lg border border-slate-300 bg-white px-3 text-sm text-slate-900 focus:border-brand-600 lg:h-10';
@endphp

<form method="get" action="{{ $pageUrl() }}" class="space-y-5" @if ($filtersSheet) id="product-filter-form" @endif>
    @foreach (array_intersect_key($filters, array_flip(['q', 'sort'])) as $key => $value)
        <input type="hidden" name="{{ $key }}" value="{{ $value }}">
    @endforeach

    @unless (in_array('category', $fixed, true))
    <div class="space-y-2">
        <label for="{{ $filterId }}-category" class="block text-sm font-semibold">Category</label>
        <select id="{{ $filterId }}-category" name="category" class="{{ $control }}">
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
    <fieldset class="lg:space-y-2.5">
        <legend class="mb-2.5 text-sm font-semibold">Offering type</legend>
        <label class="flex min-h-11 cursor-pointer items-center gap-2.5 text-sm text-slate-700 lg:min-h-6">
            <input type="radio" name="offering" value="" @checked(! isset($filters['offering'])) class="size-4 accent-brand-700">
            Any offering
        </label>
        @foreach ($offeringTypes as $offering)
            <label class="flex min-h-11 cursor-pointer items-center gap-2.5 text-sm text-slate-700 lg:min-h-6">
                <input type="radio" name="offering" value="{{ $offering->value }}" @checked(($filters['offering'] ?? null) === $offering->value) class="size-4 accent-brand-700">
                {{ $offering->getLabel() }}
            </label>
        @endforeach
    </fieldset>
    @endunless

    @if ($showPrices)
        <fieldset>
            <legend class="mb-2.5 text-sm font-semibold">Price per unit (₹)</legend>
            <div class="grid grid-cols-2 gap-2.5">
                <div class="min-w-0">
                    <label for="{{ $filterId }}-min-price" class="sr-only">Minimum price in rupees</label>
                    <input id="{{ $filterId }}-min-price" type="number" name="min_price" min="0" max="999999999999.99" step="0.01" inputmode="decimal" placeholder="Min" value="{{ $filters['min_price'] ?? '' }}" class="{{ $control }}">
                </div>
                <div class="min-w-0">
                    <label for="{{ $filterId }}-max-price" class="sr-only">Maximum price in rupees</label>
                    <input id="{{ $filterId }}-max-price" type="number" name="max_price" min="0" max="999999999999.99" step="0.01" inputmode="decimal" placeholder="Max" value="{{ $filters['max_price'] ?? '' }}" class="{{ $control }}">
                </div>
            </div>
        </fieldset>
    @endif

    <div class="space-y-2">
        <label for="{{ $filterId }}-quantity" class="block text-sm font-semibold">Your order quantity</label>
        <input id="{{ $filterId }}-quantity" type="number" name="max_moq" min="1" max="2147483647" step="1" inputmode="numeric" placeholder="Any quantity" value="{{ $filters['max_moq'] ?? '' }}" aria-describedby="{{ $filterId }}-quantity-help" class="{{ $control }}">
        <p id="{{ $filterId }}-quantity-help" class="text-xs leading-5 text-slate-600">Find offerings with a minimum order at or below your quantity.</p>
    </div>

    <div class="space-y-2">
        <label for="{{ $filterId }}-origin" class="block text-sm font-semibold">Country of origin</label>
        <select id="{{ $filterId }}-origin" name="origin" class="{{ $control }}">
            <option value="" @selected(! isset($filters['origin']))>Any country</option>
            @foreach ($origins as $code => $name)
                <option value="{{ $code }}" @selected(($filters['origin'] ?? null) === $code)>{{ $name }}</option>
            @endforeach
        </select>
    </div>

    @if ($certifications !== [])
        <div class="space-y-2">
            <label for="{{ $filterId }}-cert" class="block text-sm font-semibold">Certification</label>
            <select id="{{ $filterId }}-cert" name="cert" class="{{ $control }}">
                <option value="" @selected(! isset($filters['cert']))>Any certification</option>
                @foreach ($certifications as $certification)
                    <option value="{{ $certification }}" @selected(($filters['cert'] ?? null) === $certification)>{{ $certification }}</option>
                @endforeach
            </select>
        </div>
    @endif

    <label class="flex min-h-11 cursor-pointer items-center gap-2.5 text-sm font-medium text-slate-800 lg:min-h-6">
        <input type="checkbox" name="verified" value="1" @checked(isset($filters['verified'])) class="size-4 accent-brand-700">
        Verified suppliers only
    </label>

    @unless ($filtersSheet)
        <button type="submit" class="min-h-10 w-full cursor-pointer rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white transition-colors hover:bg-slate-700 motion-reduce:transition-none">Apply filters</button>
    @endunless
</form>

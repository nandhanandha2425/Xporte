@php
    $control = 'h-10 w-full rounded-lg border border-slate-300 bg-white px-3 text-sm text-slate-900 focus:border-brand-600';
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

    @unless (in_array('offering', $fixed, true))
    <fieldset class="space-y-2.5">
        <legend class="mb-2.5 text-sm font-semibold">Offering type</legend>
        <label class="flex min-h-6 cursor-pointer items-center gap-2.5 text-sm text-slate-700">
            <input type="radio" name="offering" value="" @checked(! isset($filters['offering'])) class="size-4 accent-brand-700">
            Any offering
        </label>
        @foreach ($offeringTypes as $offering)
            <label class="flex min-h-6 cursor-pointer items-center gap-2.5 text-sm text-slate-700">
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

    <label class="flex min-h-6 cursor-pointer items-center gap-2.5 text-sm font-medium text-slate-800">
        <input type="checkbox" name="verified" value="1" @checked(isset($filters['verified'])) class="size-4 accent-brand-700">
        Verified suppliers only
    </label>

    @unless ($filtersSheet)
        <button type="submit" class="min-h-10 w-full cursor-pointer rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white transition-colors hover:bg-slate-700 motion-reduce:transition-none">Apply filters</button>
    @endunless
</form>

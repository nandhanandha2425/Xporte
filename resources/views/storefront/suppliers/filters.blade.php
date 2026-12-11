@php
    use App\Support\Storefront\Formats;

    $control = 'filter-input h-11 w-full rounded-xl border border-slate-200 bg-slate-50 px-3.5 text-sm text-slate-900 placeholder:text-slate-400 focus:border-brand-500 focus:bg-white focus:outline-none';
    $label = 'flex items-center gap-2 text-[0.8rem] font-bold tracking-wide text-slate-800 uppercase';
@endphp

<form method="get" action="{{ route('storefront.suppliers.index') }}#showroom-results" class="space-y-4 p-4 sm:p-5">
    @if ($filterPrefix === '' || $isFiltered)
        <div class="flex items-center justify-between gap-3">
            @if ($filterPrefix === '')
                <h2 class="font-semibold text-slate-950">Filters</h2>
            @endif
            @if ($isFiltered)
                <a href="{{ route('storefront.suppliers.index') }}#showroom-results" class="text-xs font-semibold text-brand-800 hover:underline">Clear filters</a>
            @endif
        </div>
    @endif
    <label class="{{ $label }}" for="{{ $filterPrefix }}supplier-search">Search suppliers or products</label>
    <input id="{{ $filterPrefix }}supplier-search" name="q" type="search" value="{{ $filters['q'] }}" maxlength="120" placeholder="Search showrooms" class="mt-2 {{ $control }}">
    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-1">
        <div>
            <label class="{{ $label }}" for="{{ $filterPrefix }}supplier-country">Country or region</label>
            <select id="{{ $filterPrefix }}supplier-country" name="country" data-picker data-picker-search="Search" class="mt-2 {{ $control }}">
                <option value="">All countries</option>
                @foreach ($countries as $country)
                    <option value="{{ $country }}" @selected($filters['country'] === $country)>{{ Formats::country($country) }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="{{ $label }}" for="{{ $filterPrefix }}supplier-type">Business type</label>
            <select id="{{ $filterPrefix }}supplier-type" name="type" data-picker data-picker-search="Search" class="mt-2 {{ $control }}">
                <option value="">All business types</option>
                @foreach ($types as $type)
                    <option value="{{ $type->value }}" @selected($filters['type'] === $type->value)>{{ $type->getLabel() }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="{{ $label }}" for="{{ $filterPrefix }}supplier-category">Product category</label>
            <select id="{{ $filterPrefix }}supplier-category" name="category" data-picker data-picker-search="Search" class="mt-2 {{ $control }}">
                <option value="">All categories</option>
                @foreach ($categories as $category)
                    <option value="{{ $category->slug }}" @selected($filters['category'] === $category->slug)>{{ $category->name }}</option>
                @endforeach
            </select>
        </div>
        @if ($certifications !== [] || $filters['certification'] !== '')
            <div>
                <label class="{{ $label }}" for="{{ $filterPrefix }}supplier-certification">Product certification</label>
                <select id="{{ $filterPrefix }}supplier-certification" name="certification" data-picker data-picker-search="Search" class="mt-2 {{ $control }}">
                    <option value="">All certifications</option>
                    @foreach ($certifications as $certification)
                        <option value="{{ $certification }}" @selected($filters['certification'] === $certification)>{{ $certification }}</option>
                    @endforeach
                </select>
            </div>
        @endif
    </div>
    <label class="flex min-h-10 items-center gap-2 text-sm font-medium text-slate-800">
        <input type="checkbox" name="verified" value="1" @checked($filters['verified']) class="size-4 accent-brand-700">
        Verified suppliers only
    </label>
    <button class="min-h-11 w-full cursor-pointer rounded-full bg-gradient-to-br from-brand-500 to-brand-700 shadow-md shadow-brand-700/30 hover:from-brand-600 hover:to-brand-800 px-4 text-sm font-semibold text-white ">Apply filters</button>
</form>

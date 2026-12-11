@php
    use App\Support\Storefront\Formats;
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
    <label class="block text-sm font-medium text-slate-800" for="{{ $filterPrefix }}supplier-search">Search suppliers or products</label>
    <input id="{{ $filterPrefix }}supplier-search" name="q" type="search" value="{{ $filters['q'] }}" maxlength="120" placeholder="Search showrooms" class="min-h-11 w-full rounded-xl border border-slate-300 px-3 text-sm text-slate-950 placeholder:text-slate-500">
    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-1">
        <div>
            <label class="block text-sm font-medium text-slate-800" for="{{ $filterPrefix }}supplier-country">Country or region</label>
            <select id="{{ $filterPrefix }}supplier-country" name="country" class="mt-1.5 min-h-11 w-full rounded-xl border border-slate-300 bg-white px-3 text-sm text-slate-950">
                <option value="">All countries</option>
                @foreach ($countries as $country)
                    <option value="{{ $country }}" @selected($filters['country'] === $country)>{{ Formats::country($country) }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="block text-sm font-medium text-slate-800" for="{{ $filterPrefix }}supplier-type">Business type</label>
            <select id="{{ $filterPrefix }}supplier-type" name="type" class="mt-1.5 min-h-11 w-full rounded-xl border border-slate-300 bg-white px-3 text-sm text-slate-950">
                <option value="">All business types</option>
                @foreach ($types as $type)
                    <option value="{{ $type->value }}" @selected($filters['type'] === $type->value)>{{ $type->getLabel() }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="block text-sm font-medium text-slate-800" for="{{ $filterPrefix }}supplier-category">Product category</label>
            <select id="{{ $filterPrefix }}supplier-category" name="category" class="mt-1.5 min-h-11 w-full rounded-xl border border-slate-300 bg-white px-3 text-sm text-slate-950">
                <option value="">All categories</option>
                @foreach ($categories as $category)
                    <option value="{{ $category->slug }}" @selected($filters['category'] === $category->slug)>{{ $category->name }}</option>
                @endforeach
            </select>
        </div>
        @if ($certifications !== [] || $filters['certification'] !== '')
            <div>
                <label class="block text-sm font-medium text-slate-800" for="{{ $filterPrefix }}supplier-certification">Product certification</label>
                <select id="{{ $filterPrefix }}supplier-certification" name="certification" class="mt-1.5 min-h-11 w-full rounded-xl border border-slate-300 bg-white px-3 text-sm text-slate-950">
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

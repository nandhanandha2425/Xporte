{{-- The visible breadcrumb trail. Takes the same [name, url] pairs as x-storefront.seo; the last item is this page. --}}
@props(['items', 'dark' => false])
<nav aria-label="Breadcrumb" {{ $attributes->merge(['class' => $dark ? 'text-sm text-slate-300' : 'text-sm text-slate-600']) }}>
    <ol class="flex flex-wrap items-center gap-x-2 gap-y-1">
        @foreach ($items as [$name, $url])
            @if ($loop->last)
                <li aria-current="page" @class(['min-w-0 font-medium break-words', 'text-white' => $dark, 'text-slate-900' => ! $dark])>{{ $name }}</li>
            @else
                <li><a href="{{ $url }}" @class(['hover:underline', 'hover:text-white' => $dark, 'hover:text-brand-700' => ! $dark]) wire:navigate>{{ $name }}</a></li>
                <li aria-hidden="true" @class(['text-slate-400' => ! $dark, 'text-white/40' => $dark])>/</li>
            @endif
        @endforeach
    </ol>
</nav>

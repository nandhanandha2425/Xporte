{{-- The visible breadcrumb trail. Takes the same [name, url] pairs as x-storefront.seo; the last item is this page. --}}
@props(['items'])
<nav aria-label="Breadcrumb" {{ $attributes->merge(['class' => 'text-sm text-slate-600']) }}>
    <ol class="flex flex-wrap items-center gap-x-2 gap-y-1">
        @foreach ($items as [$name, $url])
            @if ($loop->last)
                <li aria-current="page" class="min-w-0 font-medium break-words text-slate-900">{{ $name }}</li>
            @else
                <li><a href="{{ $url }}" class="hover:text-brand-700 hover:underline" wire:navigate>{{ $name }}</a></li>
                <li aria-hidden="true" class="text-slate-400">/</li>
            @endif
        @endforeach
    </ol>
</nav>

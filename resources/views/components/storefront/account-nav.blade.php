{{-- Tabs between the pages of a customer's account. My Quotations joins them in Phase 5. --}}
@php
    $tabs = [
        ['account', 'Profile', 'heroicon-o-user-circle'],
        ['storefront.wishlist', 'Wishlist', 'heroicon-o-heart'],
    ];
@endphp
<nav aria-label="Your account" {{ $attributes->merge(['class' => 'flex flex-wrap items-center gap-2']) }}>
    @foreach ($tabs as [$route, $label, $icon])
        <a href="{{ route($route) }}" @if (request()->routeIs($route)) aria-current="page" @endif wire:navigate
            class="inline-flex min-h-10 items-center gap-2 rounded-full border border-slate-200 bg-white px-4 text-sm font-medium text-slate-700 transition-colors hover:border-slate-300 hover:text-slate-950 aria-[current=page]:border-slate-900 aria-[current=page]:bg-slate-900 aria-[current=page]:text-white motion-reduce:transition-none">
            @svg($icon, 'size-4 shrink-0', ['aria-hidden' => 'true'])
            {{ $label }}
        </a>
    @endforeach
    <form method="POST" action="{{ route('logout') }}" class="ml-auto">
        @csrf
        <button type="submit" class="inline-flex min-h-10 cursor-pointer items-center gap-2 rounded-full px-3 text-sm font-medium text-slate-600 hover:text-brand-800">
            @svg('heroicon-o-arrow-right-start-on-rectangle', 'size-4 shrink-0', ['aria-hidden' => 'true'])
            Sign out
        </button>
    </form>
</nav>

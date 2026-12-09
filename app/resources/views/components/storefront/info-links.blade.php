{{-- Links between the information pages (about, FAQs, contact, terms, privacy), shown beside each of them. --}}
@php
    $links = [
        ['storefront.about', 'About us', 'heroicon-o-building-storefront'],
        ['storefront.faqs', 'FAQs', 'heroicon-o-question-mark-circle'],
        ['storefront.contact', 'Contact us', 'heroicon-o-envelope'],
        ['storefront.terms', 'Terms of use', 'heroicon-o-document-text'],
        ['storefront.privacy', 'Privacy policy', 'heroicon-o-lock-closed'],
    ];
@endphp
<nav aria-label="More information" {{ $attributes->merge(['class' => 'rounded-2xl border border-slate-200 bg-white p-2']) }}>
    <ul class="grid gap-0.5">
        @foreach ($links as [$route, $label, $icon])
            <li>
                <a href="{{ route($route) }}" @if (request()->routeIs($route)) aria-current="page" @endif class="flex min-h-11 items-center gap-3 rounded-xl px-3 text-sm font-medium text-slate-700 hover:bg-slate-50 hover:text-brand-800 aria-[current=page]:bg-brand-50 aria-[current=page]:font-semibold aria-[current=page]:text-brand-800" wire:navigate.hover>
                    @svg($icon, 'size-5 shrink-0 text-slate-500', ['aria-hidden' => 'true'])
                    {{ $label }}
                </a>
            </li>
        @endforeach
    </ul>
</nav>

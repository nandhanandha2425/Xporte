{{-- The visitor's display currency. Hidden until an admin has set at least one rate in the catalog settings. --}}
@props(['id', 'dark' => false])
@php
    $currency = app(\App\Support\Storefront\DisplayCurrency::class);
@endphp
@if (count($currency->options()) > 1 && $dark && count($currency->options()) <= 6)
    {{-- Footer: a segmented pill, one submit button per currency (works without JavaScript). --}}
    <form method="POST" action="{{ route('storefront.currency') }}" {{ $attributes->class('flex flex-wrap items-center gap-x-3 gap-y-2') }}>
        @csrf
        <span id="{{ $id }}-label" class="inline-flex items-center gap-1.5 text-xs font-semibold tracking-wider text-slate-400 uppercase">
            @svg('heroicon-o-globe-alt', 'size-4 text-brand-500', ['aria-hidden' => 'true'])
            Currency
        </span>
        <div role="group" aria-labelledby="{{ $id }}-label" class="inline-flex items-center gap-0.5 rounded-full border border-white/15 bg-white/5 p-1 shadow-inner shadow-black/20">
            @foreach ($currency->options() as $code)
                <button type="submit" name="currency" value="{{ $code }}" @if ($currency->current() === $code) aria-pressed="true" @else aria-pressed="false" @endif @class([
                    'min-h-8 min-w-12 cursor-pointer rounded-full px-3.5 text-xs font-semibold tracking-wide transition-colors duration-200 motion-reduce:transition-none',
                    'bg-brand-600 text-white shadow-md shadow-black/30' => $currency->current() === $code,
                    'text-slate-300 hover:bg-white/10 hover:text-white' => $currency->current() !== $code,
                ])>{{ $code }}</button>
            @endforeach
        </div>
    </form>
@elseif (count($currency->options()) > 1)
    <form method="POST" action="{{ route('storefront.currency') }}" data-autosubmit {{ $attributes->class('flex items-center gap-1.5') }}>
        @csrf
        <label for="{{ $id }}" class="sr-only">Show prices in</label>
        <select id="{{ $id }}" name="currency" @class(['h-9 cursor-pointer rounded-lg border px-2 text-sm font-medium', 'border-slate-300 bg-white text-slate-800 hover:border-slate-400' => ! $dark, 'border-white/25 bg-white/5 text-white hover:border-white/50 [&>option]:text-slate-900' => $dark])>
            @foreach ($currency->options() as $code)
                <option value="{{ $code }}" @selected($currency->current() === $code)>{{ $code }}</option>
            @endforeach
        </select>
        <button type="submit" data-autosubmit-button @class(['h-9 cursor-pointer rounded-lg border px-2.5 text-sm font-semibold', 'border-slate-300 bg-white hover:bg-slate-100' => ! $dark, 'border-white/25 text-white hover:bg-white/10' => $dark])>Apply</button>
    </form>
@endif

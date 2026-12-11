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
@elseif (count($currency->options()) > 1 && ! $dark)
    {{-- Header: a popover list (closed by the shared menu handlers in app.js), one submit button per currency. --}}
    @php
        $names = ['INR' => ['Indian rupee', '₹'], 'USD' => ['US dollar', '$'], 'EUR' => ['Euro', '€'], 'GBP' => ['British pound', '£'], 'AED' => ['UAE dirham', 'Dh'], 'AUD' => ['Australian dollar', '$'], 'CAD' => ['Canadian dollar', '$'], 'SGD' => ['Singapore dollar', '$'], 'JPY' => ['Japanese yen', '¥']];
    @endphp
    <form method="POST" action="{{ route('storefront.currency') }}" {{ $attributes->class('relative items-center') }}>
        @csrf
        <details data-mega-menu class="currency-menu group relative">
            <summary id="{{ $id }}" aria-label="Show prices in {{ $currency->current() }}. Change currency" class="currency-menu-button">
                @svg('heroicon-o-globe-alt', 'size-4 shrink-0 text-slate-500', ['aria-hidden' => 'true'])
                <span>{{ $currency->current() }}</span>
                @svg('heroicon-o-chevron-down', 'currency-menu-chevron size-4 shrink-0 text-slate-400', ['aria-hidden' => 'true'])
            </summary>
            <div class="currency-menu-panel" role="group" aria-label="Show prices in">
                <p class="px-3 pt-2 pb-1.5 text-[0.68rem] font-bold tracking-[0.16em] text-slate-400 uppercase">Show prices in</p>
                @foreach ($currency->options() as $code)
                    @php($isCurrent = $currency->current() === $code)
                    <button type="submit" name="currency" value="{{ $code }}" aria-pressed="{{ $isCurrent ? 'true' : 'false' }}" class="currency-menu-item">
                        <span class="currency-menu-symbol">{{ $names[$code][1] ?? $code }}</span>
                        <span class="min-w-0 flex-1 text-left">
                            <span class="block text-sm font-semibold">{{ $code }}</span>
                            @isset($names[$code])
                                <span class="block text-xs text-slate-500">{{ $names[$code][0] }}</span>
                            @endisset
                        </span>
                        @if ($isCurrent)
                            @svg('heroicon-s-check-circle', 'size-5 shrink-0 text-brand-600', ['aria-hidden' => 'true'])
                        @endif
                    </button>
                @endforeach
            </div>
        </details>
    </form>
@endif

{{-- The visitor's display currency. Hidden until an admin has set at least one rate in the catalog settings. --}}
@props(['id', 'dark' => false])
@php
    $currency = app(\App\Support\Storefront\DisplayCurrency::class);
@endphp
@if (count($currency->options()) > 1)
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

{{-- The visitor's display currency. Hidden until an admin has set at least one rate in the catalog settings. --}}
@props(['id'])
@php
    $currency = app(\App\Support\Storefront\DisplayCurrency::class);
@endphp
@if (count($currency->options()) > 1)
    <form method="POST" action="{{ route('storefront.currency') }}" data-autosubmit {{ $attributes->class('flex items-center gap-1.5') }}>
        @csrf
        <label for="{{ $id }}" class="sr-only">Show prices in</label>
        <select id="{{ $id }}" name="currency" class="h-9 cursor-pointer rounded-lg border border-slate-300 bg-white px-2 text-sm font-medium text-slate-800 hover:border-slate-400">
            @foreach ($currency->options() as $code)
                <option value="{{ $code }}" @selected($currency->current() === $code)>{{ $code }}</option>
            @endforeach
        </select>
        <button type="submit" data-autosubmit-button class="h-9 cursor-pointer rounded-lg border border-slate-300 bg-white px-2.5 text-sm font-semibold hover:bg-slate-100">Apply</button>
    </form>
@endif

{{-- Said wherever prices are shown in a currency other than rupees. --}}
@php($currency = app(\App\Support\Storefront\DisplayCurrency::class))
@unless ($currency->isBase())
    <p {{ $attributes->class('text-xs text-slate-600') }}>Shown in {{ $currency->current() }} at indicative rates. Quotations are confirmed in INR.</p>
@endunless

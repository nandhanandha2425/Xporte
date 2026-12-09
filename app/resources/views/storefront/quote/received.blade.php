<div data-quote-fragment class="p-5 sm:p-8">
    <h{{ $inDialog ? 2 : 1 }} tabindex="-1" data-quote-step-heading class="text-xl font-semibold tracking-tight text-slate-950">Quotation request received</h{{ $inDialog ? 2 : 1 }}>
    <p class="mt-2 text-sm text-slate-700">Your reference is <strong>{{ $receipt['code'] }}</strong>. Look for a confirmation email from the marketplace.</p>
    @if ($receipt['warning'])
        <p class="mt-3 rounded-lg bg-amber-50 p-3 text-sm text-amber-950">{{ $receipt['warning'] }}</p>
    @endif
    <a href="{{ auth()->user()?->isCustomer() ? route('storefront.quotations.index') : route('storefront.products.index') }}" class="mt-5 inline-flex min-h-11 items-center font-semibold text-brand-800 hover:underline">{{ auth()->user()?->isCustomer() ? 'View your quotations' : 'Continue browsing' }}</a>
</div>

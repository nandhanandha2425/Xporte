{{--
    The wishlist heart for a product. Customers toggle it in place (with JavaScript the form answers in JSON; without,
    the page reloads). Guests are sent to sign in first and then back to the product. Supplier and staff accounts
    have no wishlist, so they see nothing.
--}}
@props(['slug', 'name', 'labelled' => false])
@php
    $user = auth()->user();
    $customer = $user?->isCustomer() ?? false;
    $saved = $customer && app(\App\Domain\Accounts\SavedProducts::class)->has($slug);
@endphp
@if ($user === null || $customer)
    <form method="POST" action="{{ route('storefront.wishlist.toggle', ['slug' => $slug]) }}" @if ($customer) data-wishlist-form @endif {{ $attributes }}>
        @csrf
        <button type="submit" aria-pressed="{{ $saved ? 'true' : 'false' }}"
            @if ($labelled)
                class="group inline-flex min-h-11 cursor-pointer items-center justify-center gap-2 rounded-xl border border-slate-300 bg-white px-4 text-sm font-semibold text-slate-800 transition-colors hover:border-slate-500 aria-pressed:border-brand-200 aria-pressed:bg-brand-50 aria-pressed:text-brand-800 motion-reduce:transition-none"
            @else
                aria-label="Save {{ $name }}"
                @guest title="Sign in to save products" @endguest
                class="group grid size-9 cursor-pointer place-items-center rounded-full bg-white/95 text-slate-700 shadow-sm ring-1 ring-slate-900/5 transition-colors hover:text-brand-700 aria-pressed:text-brand-600 motion-reduce:transition-none sm:size-10"
            @endif
        >
            @svg('heroicon-o-heart', 'size-5 group-aria-pressed:hidden', ['aria-hidden' => 'true'])
            @svg('heroicon-s-heart', 'hidden size-5 group-aria-pressed:block', ['aria-hidden' => 'true'])
            {{-- A toggle keeps one name; the filled heart and aria-pressed show that the product is saved. --}}
            @if ($labelled)
                <span>Save</span>
            @endif
        </button>
    </form>
@endif

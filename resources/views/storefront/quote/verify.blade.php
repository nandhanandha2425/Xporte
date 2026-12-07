@php($prefix = $inDialog ? 'quote-dialog' : 'quote-page')
<div data-quote-fragment class="p-5 sm:p-8">
    <h{{ $inDialog ? 2 : 1 }} tabindex="-1" data-quote-step-heading class="text-xl font-semibold tracking-tight text-slate-950">Check your email</h{{ $inDialog ? 2 : 1 }}>
    <p class="mt-2 text-sm text-slate-700">Enter the 6-digit code sent to {{ $email }}.</p>
    @if (session('status'))
        <p role="status" class="mt-3 text-sm text-slate-700">{{ session('status') }}</p>
    @endif
    <form method="post" action="{{ route('storefront.quote.verify.submit') }}" data-quote-submit class="mt-5 space-y-4">
        @csrf
        <input type="hidden" name="key" value="{{ $key }}">
        <div data-quote-errors tabindex="-1" class="rounded-lg bg-red-50 p-3 text-sm text-red-900" @if (! $errors->any()) hidden @endif>
            {{ $errors->first() }}
        </div>
        <label for="{{ $prefix }}-code" class="storefront-field-label max-w-xs">
            Email code
            <input id="{{ $prefix }}-code" class="storefront-input" name="code" autocomplete="one-time-code" inputmode="numeric" pattern="[0-9]{6}" minlength="6" maxlength="6" required>
        </label>
        <button type="submit" class="inline-flex min-h-11 items-center rounded-xl bg-brand-700 px-5 text-sm font-semibold text-white hover:bg-brand-800">Verify and submit</button>
    </form>
    <form method="post" action="{{ route('storefront.quote.resend') }}" data-quote-resend class="mt-4">
        @csrf
        <button type="submit" class="min-h-11 text-sm font-semibold text-brand-800 hover:underline">Send another code</button>
        <p role="status" data-quote-resend-status class="text-sm text-slate-700">{{ $resendIn > 0 ? 'You can resend the code in '.$resendIn.' seconds.' : '' }}</p>
    </form>
</div>

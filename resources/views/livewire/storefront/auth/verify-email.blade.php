<x-form.card heading="Confirm your email">
    <p class="text-sm text-slate-600">We sent a 6-digit code to <span class="font-medium text-slate-900">{{ $email }}</span>. It expires in {{ $expiryWindow }}.</p>

    <form wire:submit="verify" class="mt-6 space-y-5" novalidate>
        <x-form.field name="code" label="6-digit code" inputmode="numeric" autocomplete="one-time-code" maxlength="7" required class="text-center text-2xl tracking-[0.5em]" />
        <x-form.submit action="verify" label="Confirm email" busy="Checking…" />
    </form>

    <div class="mt-6 text-center text-sm" x-data="{ seconds: @js($resendIn) }" x-init="setInterval(() => { if (seconds > 0) seconds-- }, 1000)" wire:key="resend-{{ $resendIn }}">
        @if ($notice)
            <p role="status" class="mb-2 text-slate-700">{{ $notice }}</p>
        @endif
        <button type="button" wire:click="resend" x-bind:disabled="seconds > 0" class="font-medium text-brand-700 hover:underline disabled:cursor-not-allowed disabled:text-slate-400 disabled:no-underline">
            <span x-show="seconds === 0">Send a new code</span>
            <span x-show="seconds > 0" x-cloak>Send a new code in <span x-text="seconds"></span>s</span>
        </button>
    </div>
</x-form.card>

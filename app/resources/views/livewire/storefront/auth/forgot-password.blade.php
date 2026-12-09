<x-form.card heading="Reset your password" intro="Enter your account email and we will send you a link to choose a new password.">
    @if ($status)
        <p role="status" class="mb-5 rounded-lg bg-emerald-50 p-3 text-sm text-emerald-800">{{ $status }}</p>
    @endif
    <form wire:submit="sendLink" class="space-y-5" novalidate>
        <x-form.field name="email" label="Email address" type="email" autocomplete="email" required />
        <x-form.submit action="sendLink" label="Email me a link" busy="Sending…" />
    </form>
    <x-slot:after>
        <a href="{{ route('login') }}" class="font-medium text-brand-700 hover:underline" wire:navigate>Back to sign in</a>
    </x-slot:after>
</x-form.card>

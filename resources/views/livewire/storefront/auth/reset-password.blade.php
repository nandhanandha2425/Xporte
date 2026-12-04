<x-form.card heading="Choose a new password">
    <form wire:submit="resetPassword" class="space-y-5" novalidate>
        <x-form.field name="email" label="Email address" type="email" autocomplete="email" required />
        <x-form.field name="password" label="New password" type="password" autocomplete="new-password" required hint="At least 10 characters, with letters and numbers." />
        <x-form.field name="password_confirmation" label="Confirm new password" type="password" autocomplete="new-password" required />
        <x-form.submit action="resetPassword" label="Save password" busy="Saving…" />
    </form>
</x-form.card>

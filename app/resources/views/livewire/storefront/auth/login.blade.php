<x-form.card heading="Sign in" intro="Sign in to track your quotations and save products.">
    <form wire:submit="authenticate" class="space-y-5" novalidate>
        <x-form.field name="email" label="Email address" type="email" autocomplete="email" required />
        <x-form.field name="password" label="Password" type="password" autocomplete="current-password" required />
        <div class="flex items-center justify-between text-sm">
            <label class="flex items-center gap-2 text-slate-700">
                <input type="checkbox" wire:model="remember" class="size-4 rounded border-slate-300 text-brand-600">
                Keep me signed in
            </label>
            <a href="{{ route('password.request') }}" class="font-medium text-brand-700 hover:underline" wire:navigate>Forgot password?</a>
        </div>
        <x-form.submit action="authenticate" label="Sign in" busy="Signing in…" />
    </form>
    <x-slot:after>
        New here? <a href="{{ route('register') }}" class="font-medium text-brand-700 hover:underline" wire:navigate>Create a buyer account</a>
    </x-slot:after>
</x-form.card>

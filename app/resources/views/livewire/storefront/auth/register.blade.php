<x-form.card heading="Create a buyer account" intro="Request quotations, track offers and keep your company details in one place.">
    <form wire:submit="register" class="space-y-5" novalidate>
        <x-form.field name="name" label="Your name" autocomplete="name" required />
        <x-form.field name="email" label="Work email" type="email" autocomplete="email" required hint="We will send a 6-digit code to confirm it." />
        <x-form.field name="company_name" label="Company name" autocomplete="organization" />
        <x-form.field name="phone" label="Phone" type="tel" autocomplete="tel" />
        <x-form.field name="password" label="Password" type="password" autocomplete="new-password" required hint="At least 10 characters, with letters and numbers." />
        <x-form.field name="password_confirmation" label="Confirm password" type="password" autocomplete="new-password" required />
        <div>
            <label class="flex items-start gap-2 text-sm text-slate-700">
                <input type="checkbox" wire:model="terms" class="mt-0.5 size-4 rounded border-slate-300 text-brand-600" @error('terms') aria-invalid="true" @enderror>
                <span>I agree to the <a href="{{ route('storefront.terms') }}" target="_blank" class="font-medium text-brand-700 hover:underline">terms of use</a> and <a href="{{ route('storefront.privacy') }}" target="_blank" class="font-medium text-brand-700 hover:underline">privacy policy</a>.</span>
            </label>
            @error('terms')
                <p class="mt-1 text-sm text-red-700">{{ $message }}</p>
            @enderror
        </div>
        <x-form.submit action="register" label="Create account" busy="Creating your account…" />
    </form>
    <x-slot:after>
        Already have an account? <a href="{{ route('login') }}" class="font-medium text-brand-700 hover:underline" wire:navigate>Sign in</a>
    </x-slot:after>
</x-form.card>

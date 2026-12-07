<div class="mx-auto w-full max-w-7xl px-4 py-8 sm:px-6 sm:py-10 lg:px-8">
    <h1 class="text-2xl font-semibold tracking-tight text-slate-950 sm:text-3xl">Your account</h1>
    <p class="mt-1 text-sm text-slate-600">Signed in as <span class="font-medium text-slate-900">{{ $email }}</span></p>
    <x-storefront.account-nav class="mt-5" />

    <div class="max-w-3xl">

    <section aria-labelledby="details-heading" class="mt-8 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
        <h2 id="details-heading" class="text-lg font-semibold">Contact and company details</h2>
        <p class="mt-1 text-sm text-slate-600">Used to pre-fill your quotation requests. Never shared with suppliers.</p>
        <form wire:submit="saveProfile" class="mt-6 grid gap-5 sm:grid-cols-2" novalidate>
            <x-form.field name="name" label="Your name" autocomplete="name" required />
            <x-form.field name="phone" label="Phone" type="tel" autocomplete="tel" />
            <x-form.field name="company_name" label="Company name" autocomplete="organization" />
            <x-form.field name="gstin" label="GSTIN" autocapitalize="characters" maxlength="15" />
            <div class="sm:col-span-2"><x-form.field name="address_line1" label="Address" autocomplete="address-line1" /></div>
            <div class="sm:col-span-2"><x-form.field name="address_line2" label="Address line 2" autocomplete="address-line2" /></div>
            <x-form.field name="city" label="City" autocomplete="address-level2" />
            <div>
                <label for="field-state_code" class="block text-sm font-medium text-slate-800">State <span class="font-normal text-slate-500">(optional)</span></label>
                <select id="field-state_code" wire:model="state_code" autocomplete="address-level1" class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-base shadow-sm focus:border-brand-600 focus:ring-2 focus:ring-brand-600/20">
                    <option value="">Select a state</option>
                    @foreach ($states as $code => $state)
                        <option value="{{ $code }}">{{ $state }}</option>
                    @endforeach
                </select>
                @error('state_code')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
            </div>
            <x-form.field name="pincode" label="PIN code" inputmode="numeric" autocomplete="postal-code" maxlength="6" />
            <div class="sm:col-span-2 sm:flex sm:justify-end">
                <x-form.submit action="saveProfile" label="Save details" busy="Saving…" class="sm:w-auto" />
            </div>
        </form>
    </section>

    <section aria-labelledby="password-heading" class="mt-8 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
        <h2 id="password-heading" class="text-lg font-semibold">Password</h2>
        <form wire:submit="changePassword" class="mt-6 grid gap-5 sm:grid-cols-2" novalidate>
            <div class="sm:col-span-2"><x-form.field name="current_password" label="Current password" type="password" autocomplete="current-password" required /></div>
            <x-form.field name="password" label="New password" type="password" autocomplete="new-password" required />
            <x-form.field name="password_confirmation" label="Confirm new password" type="password" autocomplete="new-password" required />
            <div class="sm:col-span-2 sm:flex sm:justify-end">
                <x-form.submit action="changePassword" label="Change password" busy="Saving…" class="sm:w-auto" />
            </div>
        </form>
    </section>
    </div>
</div>

@php
    /**
     * @var string|null $supportEmail
     * @var string|null $supportPhone
     * @var list<string> $address
     */
    $breadcrumbs = [['Home', route('home')], ['Contact us', null]];
    $trap = \App\Http\Controllers\Storefront\ContactController::TRAP_FIELD;
    $fields = [
        ['name', 'Your name', 'text', 'name', true],
        ['email', 'Email', 'email', 'email', true],
        ['phone', 'Phone', 'tel', 'tel', false],
        ['company', 'Company', 'text', 'organization', false],
    ];
    $user = auth()->user();
    $defaults = $user?->isCustomer() ? ['name' => $user->name, 'email' => $user->email] : [];
@endphp

<x-layouts::app title="Contact us">
    <x-slot:meta>
        <x-storefront.seo
            title="Contact us"
            description="Questions about sourcing, quotations or supplying the marketplace? Send our team a message and we will reply by email."
            :canonical="route('storefront.contact')"
            :breadcrumbs="$breadcrumbs"
        />
    </x-slot:meta>

    <div class="border-b border-slate-200 bg-white">
        <div class="mx-auto max-w-7xl px-4 py-6 sm:px-6 sm:py-8 lg:px-8">
            <x-storefront.breadcrumbs :items="$breadcrumbs" class="mb-4" />
            <h1 class="text-3xl font-bold tracking-tight text-slate-950 sm:text-4xl">Contact us</h1>
            <p class="mt-2 max-w-3xl text-sm leading-6 text-slate-600 sm:text-base">Questions about sourcing, an account or becoming a supplier? Send us a message and our team will reply by email.</p>
        </div>
    </div>

    <div class="mx-auto grid max-w-7xl gap-6 px-4 py-6 sm:px-6 sm:py-10 lg:grid-cols-[minmax(0,1fr)_20rem] lg:gap-10 lg:px-8">
        <section aria-labelledby="contact-form-heading" class="min-w-0 rounded-2xl border border-slate-200 bg-white p-5 sm:p-8">
            <h2 id="contact-form-heading" class="text-lg font-bold text-slate-950">Send a message</h2>
            <p class="mt-1 text-sm text-slate-600">Need prices for a product? <a href="{{ route('storefront.quote') }}" data-quote-trigger class="font-semibold text-brand-700 hover:underline">Request a quote</a> instead, so our team can start with suppliers straight away.</p>

            @if ($errors->any())
                <div role="alert" class="mt-5 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-800">
                    Please check the {{ Str::plural('field', $errors->count()) }} marked below.
                </div>
            @endif

            <form method="POST" action="{{ route('storefront.contact.store') }}" class="mt-5 grid gap-5" novalidate>
                @csrf
                <input type="hidden" name="started_at" value="{{ old('started_at', $startedAt) }}">
                <div class="grid gap-5 sm:grid-cols-2">
                    @foreach ($fields as [$name, $label, $type, $autocomplete, $required])
                        <div>
                            <label for="contact-{{ $name }}" class="block text-sm font-medium text-slate-800">
                                {{ $label }} @unless ($required)<span class="font-normal text-slate-500">(optional)</span>@endunless
                            </label>
                            <input id="contact-{{ $name }}" name="{{ $name }}" type="{{ $type }}" value="{{ old($name, $defaults[$name] ?? '') }}" autocomplete="{{ $autocomplete }}" @if ($required) required @endif
                                maxlength="{{ ['name' => 120, 'email' => 255, 'phone' => 20, 'company' => 160][$name] }}"
                                @error($name) aria-invalid="true" aria-describedby="contact-{{ $name }}-error" @enderror
                                class="storefront-input mt-1 min-h-14 rounded-xl px-4 aria-invalid:border-red-500">
                            @error($name)
                                <p id="contact-{{ $name }}-error" class="mt-1 text-sm text-red-700">{{ $message }}</p>
                            @enderror
                        </div>
                    @endforeach
                </div>
                <div>
                    <label for="contact-subject" class="block text-sm font-medium text-slate-800">Subject</label>
                    <input id="contact-subject" name="subject" type="text" value="{{ old('subject') }}" required maxlength="200"
                        @error('subject') aria-invalid="true" aria-describedby="contact-subject-error" @enderror
                        class="storefront-input mt-1 min-h-14 rounded-xl px-4 aria-invalid:border-red-500">
                    @error('subject')
                        <p id="contact-subject-error" class="mt-1 text-sm text-red-700">{{ $message }}</p>
                    @enderror
                </div>
                <div>
                    <label for="contact-message" class="block text-sm font-medium text-slate-800">Message</label>
                    <textarea id="contact-message" name="message" rows="6" required minlength="10" maxlength="5000"
                        @error('message') aria-invalid="true" aria-describedby="contact-message-error" @enderror
                        class="storefront-input mt-1 min-h-14 rounded-xl px-4 aria-invalid:border-red-500">{{ old('message') }}</textarea>
                    @error('message')
                        <p id="contact-message-error" class="mt-1 text-sm text-red-700">{{ $message }}</p>
                    @enderror
                </div>
                {{-- Left empty by people: hidden from view, from screen readers and from the tab order. --}}
                <div class="hidden" aria-hidden="true">
                    <label for="contact-{{ $trap }}">Leave this field empty</label>
                    <input id="contact-{{ $trap }}" name="{{ $trap }}" type="text" tabindex="-1" autocomplete="off">
                </div>
                <p class="flex items-start gap-2 text-xs leading-relaxed text-slate-600">
                    @svg('heroicon-o-lock-closed', 'mt-px size-4 shrink-0 text-slate-500', ['aria-hidden' => 'true'])
                    <span>Only our team reads your message. See our <a href="{{ route('storefront.privacy') }}" class="font-medium text-brand-700 hover:underline">privacy policy</a>.</span>
                </p>
                <div>
                    <button type="submit" class="inline-flex min-h-11 w-full cursor-pointer items-center justify-center rounded-xl bg-brand-700 px-6 text-sm font-semibold text-white transition hover:bg-brand-800 motion-reduce:transition-none sm:w-auto">Send message</button>
                </div>
            </form>
        </section>

        <aside class="flex flex-col gap-4 lg:self-start">
            @if ($supportEmail || $supportPhone || $address !== [])
                <section aria-labelledby="contact-details-heading" class="rounded-2xl border border-slate-200 bg-white p-5">
                    <h2 id="contact-details-heading" class="font-bold text-slate-950">Other ways to reach us</h2>
                    <ul class="mt-3 grid gap-3 text-sm">
                        @if ($supportEmail)
                            <li class="flex items-start gap-3">
                                @svg('heroicon-o-envelope', 'mt-0.5 size-5 shrink-0 text-slate-500', ['aria-hidden' => 'true'])
                                <a href="mailto:{{ $supportEmail }}" class="font-medium break-all text-brand-700 hover:underline"><span class="sr-only">Email: </span>{{ $supportEmail }}</a>
                            </li>
                        @endif
                        @if ($supportPhone)
                            <li class="flex items-start gap-3">
                                @svg('heroicon-o-phone', 'mt-0.5 size-5 shrink-0 text-slate-500', ['aria-hidden' => 'true'])
                                <a href="tel:{{ preg_replace('/[^0-9+]/', '', $supportPhone) }}" class="font-medium text-brand-700 hover:underline"><span class="sr-only">Phone: </span>{{ $supportPhone }}</a>
                            </li>
                        @endif
                        @if ($address !== [])
                            <li class="flex items-start gap-3">
                                @svg('heroicon-o-map-pin', 'mt-0.5 size-5 shrink-0 text-slate-500', ['aria-hidden' => 'true'])
                                <address class="text-slate-700 not-italic"><span class="sr-only">Address: </span>{!! collect($address)->map(fn ($line) => e($line))->join('<br>') !!}</address>
                            </li>
                        @endif
                    </ul>
                </section>
            @endif
            <x-storefront.info-links />
        </aside>
    </div>
</x-layouts::app>

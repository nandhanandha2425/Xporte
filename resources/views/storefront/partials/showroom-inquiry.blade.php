@inject('inquiryCatalog', 'App\Domain\Catalog\ProductSearch')
@inject('inquirySettings', 'App\Settings\GeneralSettings')

@php
    $inquiryIntent = \App\Http\Controllers\Storefront\ContactController::MANUFACTURING_INTENT;
    $inquiryTrap = \App\Http\Controllers\Storefront\ContactController::TRAP_FIELD;
    $inquiryInterests = \App\Http\Controllers\Storefront\ContactController::MANUFACTURING_INTERESTS;
    $inquiryUnsureCategory = \App\Http\Controllers\Storefront\ContactController::UNSURE_CATEGORY;
    $isInquiryRetry = old('intent') === $inquiryIntent;
    $inquiryOld = static function (string $field, string $default = '') use ($isInquiryRetry): string {
        $value = $isInquiryRetry ? old($field) : null;

        return is_scalar($value) ? (string) $value : $default;
    };
    $inquirySupplier = \App\Http\Controllers\Storefront\ContactController::manufacturingSupplier(
        $isInquiryRetry ? old('supplier') : request()->query('supplier'),
    );
    $inquiryCategory = $inquiryOld('category', is_string(request()->query('category')) ? request()->query('category') : '');
    $inquirySelections = $isInquiryRetry && is_array(old('interests')) ? old('interests') : [];
    $inquiryErrors = $errors->getBag('showroomInquiry');
    $inquiryUser = auth()->user();
    $inquiryDefaults = $inquiryUser?->isCustomer() ? ['name' => $inquiryUser->name, 'email' => $inquiryUser->email] : [];
    $inquiryFields = [
        ['name', 'Full name', 'text', 'name', 120, true, ''],
        ['company', 'Company name', 'text', 'organization', 160, true, ''],
        ['email', 'Email address', 'email', 'email', 255, true, ''],
        ['phone', 'Phone number', 'tel', 'tel', 20, true, 'Include your country code'],
        ['quantity', 'Estimated quantity', 'text', 'off', 80, false, 'e.g. 500 pieces'],
        ['target_price', 'Target price range', 'text', 'off', 100, false, 'e.g. USD 8–12 per unit'],
    ];
    $inquiryWhatsapp = config('marketplace.support_whatsapp');
    $inquiryPhone = preg_replace('/[^0-9+]/', '', $inquirySettings->support_phone ?? '');
    $inquiryAddress = collect([$inquirySettings->address_line1, $inquirySettings->address_line2, $inquirySettings->city, $inquirySettings->pincode])->filter()->join(', ');
@endphp

<section id="inquiry" aria-labelledby="showroom-inquiry-title" class="relative isolate scroll-mt-20 overflow-hidden bg-[#101d2e] text-white">
    <img src="{{ asset('images/storefront/sourcing-warehouse.webp') }}"
        srcset="{{ asset('images/storefront/sourcing-warehouse-800.webp') }} 800w, {{ asset('images/storefront/sourcing-warehouse.webp') }} 1200w" sizes="100vw"
        alt="" loading="lazy" decoding="async" width="1200" height="800" class="pointer-events-none absolute inset-0 -z-20 h-full w-full object-cover object-center opacity-30" aria-hidden="true">
    <div class="absolute inset-0 -z-10 bg-linear-to-r from-[#101d2e] via-[#101d2e]/90 to-[#101d2e]/65" aria-hidden="true"></div>

    <div class="mx-auto grid max-w-7xl items-start gap-10 px-4 py-14 sm:px-6 sm:py-20 lg:grid-cols-[0.85fr_1fr] lg:gap-16 lg:px-8">
        <div class="min-w-0 lg:py-8">
            <h2 id="showroom-inquiry-title" class="max-w-md text-balance text-4xl font-bold tracking-tight sm:text-5xl lg:text-6xl">Bring your next collection to life.</h2>
            <p class="mt-5 max-w-md text-lg leading-relaxed text-slate-200">Share your product brief with XPORTE. Our sourcing team can help you find a manufacturer, request samples and plan production.</p>

            <ul class="mt-8 grid max-w-sm gap-3 text-sm font-semibold text-slate-100">
                <li class="flex items-center gap-3">@svg('heroicon-o-check-circle', 'size-5 shrink-0 text-brand-200', ['aria-hidden' => 'true']) Factory and product matching</li>
                <li class="flex items-center gap-3">@svg('heroicon-o-check-circle', 'size-5 shrink-0 text-brand-200', ['aria-hidden' => 'true']) Sampling and quotation support</li>
                <li class="flex items-center gap-3">@svg('heroicon-o-check-circle', 'size-5 shrink-0 text-brand-200', ['aria-hidden' => 'true']) Custom products and branding</li>
            </ul>

            <div class="mt-9 grid max-w-sm gap-2 text-sm">
                @if (is_scalar($inquiryWhatsapp) && preg_match('/\A\+?([1-9][0-9]{6,14})\z/', (string) $inquiryWhatsapp, $inquiryWhatsappMatch))
                    <a href="https://wa.me/{{ $inquiryWhatsappMatch[1] }}" class="flex min-h-11 items-center gap-3 rounded-xl border border-white/20 bg-white/10 px-4 py-3 font-medium hover:bg-white/15">
                        @svg('heroicon-o-chat-bubble-left-right', 'size-5 shrink-0 text-brand-200', ['aria-hidden' => 'true']) Chat on WhatsApp
                    </a>
                @endif
                @if ($inquirySettings->support_email)
                    <a href="mailto:{{ $inquirySettings->support_email }}" class="flex min-h-11 items-center gap-3 rounded-xl border border-white/20 bg-white/10 px-4 py-3 font-medium wrap-anywhere hover:bg-white/15">
                        @svg('heroicon-o-envelope', 'size-5 shrink-0 text-brand-200', ['aria-hidden' => 'true']) {{ $inquirySettings->support_email }}
                    </a>
                @endif
                @if ($inquiryPhone)
                    <a href="tel:{{ $inquiryPhone }}" class="flex min-h-11 items-center gap-3 rounded-xl border border-white/20 bg-white/10 px-4 py-3 font-medium hover:bg-white/15">
                        @svg('heroicon-o-phone', 'size-5 shrink-0 text-brand-200', ['aria-hidden' => 'true']) {{ $inquirySettings->support_phone }}
                    </a>
                @endif
                @if ($inquiryAddress !== '')
                    <address class="flex items-start gap-3 rounded-xl border border-white/20 bg-white/10 px-4 py-3 leading-relaxed not-italic">
                        @svg('heroicon-o-map-pin', 'mt-0.5 size-5 shrink-0 text-brand-200', ['aria-hidden' => 'true']) <span><span class="sr-only">XPORTE office</span>{{ $inquiryAddress }}</span>
                    </address>
                @endif
                <a href="{{ route('storefront.contact') }}" class="inline-flex min-h-11 w-fit items-center gap-2 py-2 font-semibold text-brand-200 underline decoration-brand-200/50 underline-offset-4 transition hover:text-white">Contact XPORTE @svg('heroicon-o-arrow-up-right', 'size-4', ['aria-hidden' => 'true'])</a>
            </div>
        </div>

        <div class="min-w-0 rounded-[1.75rem] bg-white p-5 text-slate-950 shadow-2xl sm:p-8">
            <div class="flex items-start gap-4">
                <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-brand-50 text-brand-800">@svg('heroicon-o-document-text', 'size-6', ['aria-hidden' => 'true'])</span>
                <div>
                    <h3 class="text-xl font-bold tracking-tight sm:text-2xl">Send a manufacturing inquiry</h3>
                    <p class="mt-1 text-sm leading-relaxed text-slate-600">Tell us what you need and our team will reply by email.</p>
                </div>
            </div>

            @if (session('showroom_inquiry_status'))
                <p role="status" class="mt-5 rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-sm font-medium text-emerald-900">{{ session('showroom_inquiry_status') }}</p>
            @endif
            @if ($inquiryErrors->any())
                <p role="alert" class="mt-5 rounded-xl border border-red-200 bg-red-50 p-3 text-sm font-medium text-red-800">{{ $inquiryErrors->first('supplier') ?: 'Please check the highlighted fields and send your inquiry again.' }}</p>
            @endif

            <form method="POST" action="{{ route('storefront.contact.store') }}" class="mt-6 grid gap-4 sm:grid-cols-2">
                @csrf
                <input type="hidden" name="intent" value="{{ $inquiryIntent }}">
                <input type="hidden" name="started_at" value="{{ \Illuminate\Support\Facades\Crypt::encryptString((string) now()->getTimestamp()) }}">
                <div class="hidden" aria-hidden="true">
                    <label for="inquiry-{{ $inquiryTrap }}">Leave this field empty</label>
                    <input id="inquiry-{{ $inquiryTrap }}" name="{{ $inquiryTrap }}" type="text" tabindex="-1" autocomplete="off">
                </div>

                @if ($inquirySupplier)
                    <input type="hidden" name="supplier" value="{{ $inquirySupplier->slug }}">
                    <div class="rounded-xl border border-brand-200 bg-brand-50 px-4 py-2.5 text-sm text-slate-800 sm:col-span-2">
                        Requested showroom <a href="{{ route('storefront.suppliers.show', $inquirySupplier->slug) }}" class="ml-1 font-semibold text-brand-800 underline underline-offset-2">{{ $inquirySupplier->display_name }}</a>
                    </div>
                @endif

                @foreach (array_slice($inquiryFields, 0, 4) as $field)
                    @include('storefront.partials.showroom-inquiry-field', ['field' => $field])
                @endforeach

                <div class="min-w-0 sm:col-span-2">
                    <label for="inquiry-category" class="block text-sm font-semibold text-slate-800">Product category</label>
                    <select id="inquiry-category" name="category" required @error('category', 'showroomInquiry') aria-invalid="true" aria-describedby="inquiry-category-error" @enderror class="storefront-input mt-1 aria-invalid:border-red-500">
                        <option value="">Select a product category</option>
                        @foreach ($inquiryCatalog->categoryTree() as $group)
                            <option value="{{ $group['category']->slug }}" @selected($inquiryCategory === $group['category']->slug)>{{ $group['category']->name }}</option>
                            @foreach ($group['children'] as $child)
                                <option value="{{ $child->slug }}" @selected($inquiryCategory === $child->slug)>{{ $group['category']->name }} / {{ $child->name }}</option>
                            @endforeach
                        @endforeach
                        <option value="{{ $inquiryUnsureCategory }}" @selected($inquiryCategory === $inquiryUnsureCategory)>Other or not sure yet</option>
                    </select>
                    @error('category', 'showroomInquiry')
                        <p id="inquiry-category-error" class="mt-1 text-sm text-red-700">{{ $message }}</p>
                    @enderror
                </div>

                <div class="min-w-0 sm:col-span-2">
                    <label for="inquiry-message" class="block text-sm font-semibold text-slate-800">Manufacturing requirements</label>
                    <textarea id="inquiry-message" name="message" rows="4" minlength="10" maxlength="5000" required placeholder="Describe your product, materials, specifications and delivery needs."
                        @error('message', 'showroomInquiry') aria-invalid="true" aria-describedby="inquiry-message-error" @enderror class="storefront-input mt-1 resize-y py-2.5 aria-invalid:border-red-500">{{ $inquiryOld('message') }}</textarea>
                    @error('message', 'showroomInquiry')
                        <p id="inquiry-message-error" class="mt-1 text-sm text-red-700">{{ $message }}</p>
                    @enderror
                </div>

                @foreach (array_slice($inquiryFields, 4) as $field)
                    @include('storefront.partials.showroom-inquiry-field', ['field' => $field])
                @endforeach

                <fieldset class="min-w-0 border-t border-slate-200 pt-2 sm:col-span-2" @if ($inquiryErrors->has('interests') || $inquiryErrors->has('interests.*')) aria-describedby="inquiry-interests-error" @endif>
                    <legend class="pr-2 text-sm font-semibold text-slate-800">I’m interested in <span class="font-normal text-slate-600">(optional)</span></legend>
                    <div class="grid gap-x-4 sm:grid-cols-2">
                        @foreach ($inquiryInterests as $key => $interest)
                            <label class="flex min-h-10 cursor-pointer items-center gap-2.5 text-sm text-slate-700">
                                <input type="checkbox" name="interests[]" value="{{ $key }}" @checked(in_array($key, $inquirySelections, true)) class="size-4 shrink-0 accent-brand-700"> {{ $interest }}
                            </label>
                        @endforeach
                    </div>
                    @if ($inquiryErrors->has('interests') || $inquiryErrors->has('interests.*'))
                        <p id="inquiry-interests-error" class="mt-1 text-sm text-red-700">Choose from the interests listed above.</p>
                    @endif
                </fieldset>

                <div class="sm:col-span-2">
                    <button type="submit" class="flex min-h-12 w-full cursor-pointer items-center justify-center gap-3 rounded-xl bg-brand-700 px-5 text-sm font-bold text-white transition-colors hover:bg-brand-800 motion-reduce:transition-none">
                        Submit inquiry @svg('heroicon-o-arrow-right', 'size-5', ['aria-hidden' => 'true'])
                    </button>
                    <p class="mt-3 text-xs leading-relaxed text-slate-600">Your contact details stay with the XPORTE team. <a href="{{ route('storefront.privacy') }}" class="font-semibold text-brand-800 underline underline-offset-2">Privacy policy</a></p>
                </div>
            </form>
        </div>
    </div>
</section>

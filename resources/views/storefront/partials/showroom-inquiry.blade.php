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
        ['name', 'Full name', 'text', 'name', 120, true, 'e.g. Alex Morgan'],
        ['company', 'Company name', 'text', 'organization', 160, true, 'e.g. Northwind Apparel Ltd'],
        ['email', 'Email address', 'email', 'email', 255, true, 'you@company.com'],
        ['phone', 'Phone number', 'tel', 'tel', 20, true, 'Include your country code'],
        ['quantity', 'Estimated quantity', 'text', 'off', 80, false, 'e.g. 500 pieces'],
        ['target_price', 'Target price range', 'text', 'off', 100, false, 'e.g. USD 8–12 per unit'],
    ];
    $inquiryWhatsapp = config('marketplace.support_whatsapp');
    $inquiryPhone = preg_replace('/[^0-9+]/', '', $inquirySettings->support_phone ?? '');
    $inquiryAddress = collect([$inquirySettings->address_line1, $inquirySettings->address_line2, $inquirySettings->city, $inquirySettings->pincode])->filter()->join(', ');
@endphp

<section id="inquiry" aria-labelledby="showroom-inquiry-title" class="inquiry-section" data-inquiry-section>
    <div class="inquiry-backdrop" aria-hidden="true">
        <img src="{{ asset('images/storefront/sourcing-warehouse.webp') }}"
            srcset="{{ asset('images/storefront/sourcing-warehouse-800.webp') }} 800w, {{ asset('images/storefront/sourcing-warehouse.webp') }} 1200w" sizes="100vw"
            alt="" loading="lazy" decoding="async" width="1200" height="800" class="inquiry-photo">
        <div class="inquiry-aura"></div>
        <div class="inquiry-grid"></div>
    </div>

    <div class="inquiry-layout">
        <div class="inquiry-intro">
            <h2 id="showroom-inquiry-title" class="inquiry-title">Bring your next collection to life.</h2>
            <p class="inquiry-description">Share your product brief with XPORTE. Our sourcing team can help you find a manufacturer, request samples and plan production.</p>

            <ul class="inquiry-benefits">
                <li><span>@svg('heroicon-o-check', 'inquiry-check', ['aria-hidden' => 'true'])</span> Factory and product matching</li>
                <li><span>@svg('heroicon-o-check', 'inquiry-check', ['aria-hidden' => 'true'])</span> Sampling and quotation support</li>
                <li><span>@svg('heroicon-o-check', 'inquiry-check', ['aria-hidden' => 'true'])</span> Custom products and branding</li>
            </ul>

            <ol class="inquiry-journey" aria-hidden="true">
                <li>Brief</li>
                <li>Match</li>
                <li>Sample</li>
                <li>Production</li>
            </ol>

            <div class="inquiry-contacts">
                @if (is_scalar($inquiryWhatsapp) && preg_match('/\A\+?([1-9][0-9]{6,14})\z/', (string) $inquiryWhatsapp, $inquiryWhatsappMatch))
                    <a href="https://wa.me/{{ $inquiryWhatsappMatch[1] }}" class="inquiry-contact-tile">
                        @svg('heroicon-o-chat-bubble-left-right', 'inquiry-contact-icon', ['aria-hidden' => 'true'])
                        <span>Chat on WhatsApp</span>
                        @svg('heroicon-o-arrow-up-right', 'inquiry-contact-arrow', ['aria-hidden' => 'true'])
                    </a>
                @endif
                @if ($inquirySettings->support_email)
                    <a href="mailto:{{ $inquirySettings->support_email }}" class="inquiry-contact-tile">
                        @svg('heroicon-o-envelope', 'inquiry-contact-icon', ['aria-hidden' => 'true'])
                        <span>{{ $inquirySettings->support_email }}</span>
                        @svg('heroicon-o-arrow-up-right', 'inquiry-contact-arrow', ['aria-hidden' => 'true'])
                    </a>
                @endif
                @if ($inquiryPhone)
                    <a href="tel:{{ $inquiryPhone }}" class="inquiry-contact-tile">
                        @svg('heroicon-o-phone', 'inquiry-contact-icon', ['aria-hidden' => 'true'])
                        <span>{{ $inquirySettings->support_phone }}</span>
                        @svg('heroicon-o-arrow-up-right', 'inquiry-contact-arrow', ['aria-hidden' => 'true'])
                    </a>
                @endif
                @if ($inquiryAddress !== '')
                    <address class="inquiry-contact-tile inquiry-contact-address">
                        @svg('heroicon-o-map-pin', 'inquiry-contact-icon', ['aria-hidden' => 'true'])
                        <span><span class="sr-only">XPORTE office</span>{{ $inquiryAddress }}</span>
                    </address>
                @endif
                <a href="{{ route('storefront.contact') }}" class="inquiry-contact-link">Contact XPORTE @svg('heroicon-o-arrow-up-right', 'inquiry-contact-arrow', ['aria-hidden' => 'true'])</a>
            </div>
        </div>

        <div class="inquiry-card" data-inquiry-card>
            <div class="inquiry-card-inner">
                <div class="inquiry-card-header">
                    <span class="inquiry-card-icon">@svg('heroicon-o-document-text', 'size-6', ['aria-hidden' => 'true'])</span>
                    <div>
                        <h3>Send a manufacturing inquiry</h3>
                        <p>Tell us what you need and our team will reply by email.</p>
                    </div>
                </div>

                <div class="inquiry-progress" data-inquiry-progress aria-hidden="true">
                    <div class="inquiry-progress-label" aria-hidden="true">
                        <span>Required fields</span>
                        <span data-inquiry-progress-count></span>
                    </div>
                    <div class="inquiry-progress-track" role="progressbar" aria-label="Required fields complete" aria-valuenow="0" data-inquiry-progress-track>
                        <span class="inquiry-progress-fill"></span>
                    </div>
                </div>

                @if ($inquiryErrors->any())
                    <p role="alert" class="inquiry-feedback inquiry-feedback-error">{{ $inquiryErrors->first('supplier') ?: 'Please check the highlighted fields and send your inquiry again.' }}</p>
                @elseif (session('showroom_inquiry_status'))
                    <p role="status" class="inquiry-feedback inquiry-feedback-success">{{ session('showroom_inquiry_status') }}</p>
                @endif

                <form method="POST" action="{{ route('storefront.contact.store') }}" class="inquiry-form" data-inquiry-form>
                    @csrf
                    <input type="hidden" name="intent" value="{{ $inquiryIntent }}">
                    <input type="hidden" name="started_at" value="{{ \Illuminate\Support\Facades\Crypt::encryptString((string) now()->getTimestamp()) }}">
                    <div class="hidden" aria-hidden="true">
                        <label for="inquiry-{{ $inquiryTrap }}">Leave this field empty</label>
                        <input id="inquiry-{{ $inquiryTrap }}" name="{{ $inquiryTrap }}" type="text" tabindex="-1" autocomplete="off">
                    </div>

                    @if ($inquirySupplier)
                        <div class="inquiry-supplier inquiry-wide">
                            <input type="hidden" name="supplier" value="{{ $inquirySupplier->slug }}">
                            Requested showroom <a href="{{ route('storefront.suppliers.show', $inquirySupplier->slug) }}">{{ $inquirySupplier->display_name }}</a>
                        </div>
                    @endif

                    @foreach (array_slice($inquiryFields, 0, 4) as $field)
                        @include('storefront.partials.showroom-inquiry-field', ['field' => $field])
                    @endforeach

                    <div class="inquiry-field inquiry-wide">
                        <div class="inquiry-control inquiry-control-select">
                            <label for="inquiry-category" class="inquiry-label">Product category</label>
                            <select id="inquiry-category" name="category" required @error('category', 'showroomInquiry') aria-invalid="true" aria-describedby="inquiry-category-error" @enderror class="inquiry-input">
                                <option value="">Select a product category</option>
                                @foreach ($inquiryCatalog->categoryTree() as $group)
                                    <option value="{{ $group['category']->slug }}" data-group="{{ $group['category']->name }}" data-thumb="{{ file_exists(public_path('images/storefront/categories/'.$group['category']->slug.'.webp')) ? asset('images/storefront/categories/'.$group['category']->slug.'.webp') : '' }}" @selected($inquiryCategory === $group['category']->slug)>{{ $group['category']->name }}</option>
                                    @foreach ($group['children'] as $child)
                                        <option value="{{ $child->slug }}" data-group="{{ $group['category']->name }}" data-child="{{ $child->name }}" @selected($inquiryCategory === $child->slug)>{{ $group['category']->name }} / {{ $child->name }}</option>
                                    @endforeach
                                @endforeach
                                <option value="{{ $inquiryUnsureCategory }}" @selected($inquiryCategory === $inquiryUnsureCategory)>Other or not sure yet</option>
                            </select>
                            @svg('heroicon-o-check', 'inquiry-valid', ['aria-hidden' => 'true'])
                            @svg('heroicon-o-chevron-down', 'inquiry-chevron', ['aria-hidden' => 'true'])
                        </div>
                        @error('category', 'showroomInquiry')
                            <p id="inquiry-category-error" class="inquiry-error">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="inquiry-field inquiry-wide">
                        <div class="inquiry-control inquiry-control-message">
                            <label for="inquiry-message" class="inquiry-label">Manufacturing requirements</label>
                            <textarea id="inquiry-message" name="message" rows="4" minlength="10" maxlength="5000" required placeholder="Describe your product, materials, specifications and delivery needs."
                                @error('message', 'showroomInquiry') aria-invalid="true" aria-describedby="inquiry-message-error" @enderror class="inquiry-input">{{ $inquiryOld('message') }}</textarea>
                            @svg('heroicon-o-check', 'inquiry-valid', ['aria-hidden' => 'true'])
                        </div>
                        <div class="inquiry-message-meta">
                            @error('message', 'showroomInquiry')
                                <p id="inquiry-message-error" class="inquiry-error">{{ $message }}</p>
                            @enderror
                            <span class="inquiry-counter" data-inquiry-counter aria-hidden="true"></span>
                        </div>
                    </div>

                    @foreach (array_slice($inquiryFields, 4) as $field)
                        @include('storefront.partials.showroom-inquiry-field', ['field' => $field])
                    @endforeach

                    <fieldset class="inquiry-interests inquiry-wide" @if ($inquiryErrors->has('interests') || $inquiryErrors->has('interests.*')) aria-describedby="inquiry-interests-error" @endif>
                        <legend>I’m interested in <span>(optional)</span></legend>
                        <div class="inquiry-interest-options">
                            @foreach ($inquiryInterests as $key => $interest)
                                <label class="inquiry-chip">
                                    <input type="checkbox" name="interests[]" value="{{ $key }}" @checked(in_array($key, $inquirySelections, true)) class="sr-only">
                                    <span class="inquiry-chip-icon" aria-hidden="true">
                                        @svg('heroicon-o-plus', 'inquiry-chip-plus')
                                        @svg('heroicon-o-check', 'inquiry-chip-check')
                                    </span>
                                    {{ $interest }}
                                </label>
                            @endforeach
                        </div>
                        @if ($inquiryErrors->has('interests') || $inquiryErrors->has('interests.*'))
                            <p id="inquiry-interests-error" class="inquiry-error">Choose from the interests listed above.</p>
                        @endif
                    </fieldset>

                    <div class="inquiry-wide">
                        <button type="submit" class="inquiry-submit" data-inquiry-submit>
                            <span class="inquiry-submit-ready">Submit inquiry @svg('heroicon-o-arrow-right', 'inquiry-submit-arrow', ['aria-hidden' => 'true'])</span>
                            <span class="inquiry-submit-pending">Sending inquiry… <span class="inquiry-spinner" aria-hidden="true"></span></span>
                        </button>
                        <p class="inquiry-privacy">Your contact details stay with the XPORTE team. <a href="{{ route('storefront.privacy') }}">Privacy policy</a></p>
                    </div>
                </form>
                <span role="status" class="sr-only" data-inquiry-submit-status></span>
            </div>
        </div>
    </div>
</section>

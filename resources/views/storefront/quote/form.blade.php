@use('App\Support\Storefront\Formats')
@php
    $prefix = $inDialog ? 'quote-dialog' : 'quote-page';
    $image = $product?->images[0] ?? null;
    $offerings = $product?->offerings ?? [];
@endphp
<div data-quote-fragment class="storefront-quote-grid">
    <aside aria-label="Quotation summary" class="bg-slate-50 px-5 py-5 sm:px-6">
        @if ($product)
            <div class="flex items-center gap-3 sm:flex-col sm:items-start">
                @if ($image)
                    <img src="{{ $image['url'] }}" alt="" class="size-16 shrink-0 rounded-xl bg-slate-100 object-cover sm:aspect-[4/3] sm:h-auto sm:w-full" width="{{ $image['width'] ?? 640 }}" height="{{ $image['height'] ?? 480 }}">
                @endif
                <div class="min-w-0">
                    @if ($offering)
                        <p class="mb-1 text-xs font-semibold text-brand-800" data-quote-offering-label>{{ $offering->type->getLabel() }}</p>
                    @endif
                    <h2 class="text-sm font-semibold text-slate-950 sm:text-base">{{ $product->name }}</h2>
                    @if ($product->vendor)
                        <p class="mt-0.5 truncate text-xs text-slate-600">{{ $product->vendor->name }}</p>
                    @endif
                    @if ($offering)
                        <p class="mt-1 text-xs text-slate-600 sm:text-sm" data-quote-moq-label>Minimum order {{ Formats::quantity($offering->moq, $product->unit) }}</p>
                    @endif
                </div>
            </div>
        @else
            <h2 class="text-sm font-semibold text-slate-950 sm:text-base">Sourcing requirements</h2>
            <p class="mt-1 text-sm leading-relaxed text-slate-600">Tell us what you need, how much, and where it should be delivered.</p>
        @endif

        <ul class="mt-4 hidden space-y-2.5 border-t border-slate-200 pt-4 text-sm leading-snug text-slate-600 sm:block">
            @if (! $buyer?->hasVerifiedEmail())
                <li>Confirm your email with a one-time code.</li>
            @endif
            <li>Our team checks prices and terms with suppliers.</li>
            <li>You receive a quotation PDF to accept or discuss.</li>
        </ul>
        <p class="mt-4 hidden items-start gap-2 border-t border-slate-200 pt-4 text-xs leading-relaxed text-slate-600 sm:flex">
            @svg('heroicon-o-lock-closed', 'mt-px size-4 shrink-0 text-slate-500', ['aria-hidden' => 'true'])
            Your contact details are shared only with the marketplace team, never with suppliers.
        </p>
    </aside>

    <div class="min-w-0 px-5 pt-5 sm:px-7 sm:pt-6">
        <form method="POST" action="{{ route('storefront.quote.store') }}" enctype="multipart/form-data" data-quote-submit class="space-y-5">
            @csrf
            <input type="hidden" name="key" value="{{ old('key', $requestKey) }}">
            <input type="hidden" name="started" value="{{ $formStarted }}">
            <input type="text" name="website" hidden tabindex="-1" autocomplete="off">
            <div data-quote-errors tabindex="-1" class="rounded-lg bg-red-50 p-3 text-sm text-red-900" @if (! $errors->any()) hidden @endif>
                {{ $errors->first() }}
            </div>
            @if ($product)
                <input type="hidden" name="product" value="{{ $product->slug }}">
                @if ($offering && count($offerings) === 1)
                    <input type="hidden" name="offering" value="{{ $offering->type->value }}">
                @endif
            @endif
            <fieldset>
                <legend class="text-base font-semibold text-slate-950">Request details</legend>

                @if (count($offerings) > 1)
                    <div class="mt-3" role="radiogroup" aria-labelledby="{{ $prefix }}-type-label">
                        <p id="{{ $prefix }}-type-label" class="text-sm font-medium text-slate-800">Sourcing type</p>
                        <div @class(['mt-1.5 grid gap-2', 'grid-cols-2' => count($offerings) === 2, 'sm:grid-cols-3' => count($offerings) >= 3])>
                            @foreach ($offerings as $option)
                                <label class="storefront-choice">
                                    <input type="radio" name="offering" value="{{ $option->type->value }}" @checked(old('offering', $offering?->type->value) === $option->type->value)
                                        data-moq="{{ $option->moq }}" data-moq-text="Minimum order {{ Formats::quantity($option->moq, $product->unit) }}" data-label="{{ $option->type->getLabel() }}" class="sr-only">
                                    <span class="block text-sm font-semibold text-slate-900">{{ $option->type->getLabel() }}</span>
                                    <span class="block text-xs text-slate-600">Min. {{ Formats::quantity($option->moq, $product->unit) }}</span>
                                </label>
                            @endforeach
                        </div>
                    </div>
                @endif

                <div class="mt-3.5 grid gap-3.5 sm:grid-cols-2">
                    @if (! $product)
                        <label for="{{ $prefix }}-product" class="storefront-field-label sm:col-span-2">
                            Product needed
                            <input id="{{ $prefix }}-product" name="product_name" value="{{ old('product_name') }}" required maxlength="200" placeholder="e.g. Recycled shipping boxes" class="storefront-input">
                        </label>
                    @endif
                    <label for="{{ $prefix }}-quantity" class="storefront-field-label">
                        <span>Quantity @if ($product)<span class="font-normal text-slate-600">({{ Formats::unit($product->unit, 2) }})</span>@endif</span>
                        <input id="{{ $prefix }}-quantity" name="quantity" value="{{ old('quantity') }}" required type="number" inputmode="numeric" min="{{ $offering?->moq ?? 1 }}" max="2000000000" data-quote-quantity
                            placeholder="{{ $offering ? 'Minimum '.Formats::number($offering->moq) : 'e.g. 500' }}" class="storefront-input">
                    </label>
                    <label for="{{ $prefix }}-needed-by" class="storefront-field-label">
                        <span>Needed by <span class="font-normal text-slate-600">(optional)</span></span>
                        <input id="{{ $prefix }}-needed-by" name="expected_by" value="{{ old('expected_by') }}" type="date" min="{{ now()->toDateString() }}" class="storefront-input">
                    </label>
                    @foreach ($product?->variants ?? [] as $index => $variant)
                        <label for="{{ $prefix }}-variant-{{ $index }}" class="storefront-field-label">
                            {{ $variant['label'] }}
                            <select id="{{ $prefix }}-variant-{{ $index }}" name="variants[{{ $index }}]" class="storefront-input">
                                <option value="">Any or mixed</option>
                                @foreach ($variant['options'] as $choice)
                                    <option @selected(old('variants.'.$index) === $choice)>{{ $choice }}</option>
                                @endforeach
                            </select>
                        </label>
                    @endforeach
                    <label for="{{ $prefix }}-destination" class="storefront-field-label sm:col-span-2">
                        Delivery state or UT
                        <select id="{{ $prefix }}-destination" name="destination" required data-quote-destination class="storefront-input">
                            <option value="">Choose state or UT</option>
                            @foreach (\App\Support\Tax\IndianStates::options() as $code => $label)
                                <option value="{{ $code }}" @selected(old('destination') === (string) $code)>{{ $label }}</option>
                            @endforeach
                            <option value="international" @selected(old('destination') === 'international')>Outside India</option>
                        </select>
                    </label>
                    <label for="{{ $prefix }}-country" class="storefront-field-label" data-quote-country-field>
                        Country code (for international delivery)
                        <input id="{{ $prefix }}-country" name="country" value="{{ old('country') }}" maxlength="2" pattern="[A-Za-z]{2}" placeholder="e.g. AE" class="storefront-input">
                    </label>
                    <label for="{{ $prefix }}-city" class="storefront-field-label">
                        Delivery city (optional)
                        <input id="{{ $prefix }}-city" name="city" value="{{ old('city') }}" maxlength="80" class="storefront-input">
                    </label>
                    <label for="{{ $prefix }}-pincode" class="storefront-field-label">
                        Postal code (optional)
                        <input id="{{ $prefix }}-pincode" name="pincode" value="{{ old('pincode') }}" autocomplete="postal-code" maxlength="10" class="storefront-input">
                    </label>
                    <label for="{{ $prefix }}-specifications" class="storefront-field-label sm:col-span-2">
                        <span>Requirements <span class="font-normal text-slate-600">(optional)</span></span>
                        <textarea id="{{ $prefix }}-specifications" name="requirements" maxlength="4000" rows="3" placeholder="Specifications, packaging, branding or delivery details" class="storefront-input resize-y">{{ old('requirements') }}</textarea>
                    </label>
                    <label for="{{ $prefix }}-attachment" class="storefront-field-label sm:col-span-2">
                        <span>Reference file <span class="font-normal text-slate-600">(optional)</span></span>
                        <input type="file" name="attachment" id="{{ $prefix }}-attachment" accept=".pdf,.docx,.xlsx,.png,.jpg,.jpeg,.webp" aria-describedby="{{ $prefix }}-file-help" class="storefront-file-input">
                        <span id="{{ $prefix }}-file-help" class="text-xs font-normal text-slate-600">PDF, DOCX, XLSX or image, up to 10 MB</span>
                    </label>
                </div>
            </fieldset>

            <div role="group" aria-labelledby="{{ $prefix }}-contact-heading" class="border-t border-slate-200 pt-4">
                <p id="{{ $prefix }}-contact-heading" class="text-base font-semibold text-slate-950">Your contact details</p>
                <div class="mt-3 grid gap-3.5 sm:grid-cols-2">
                    <label for="{{ $prefix }}-name" class="storefront-field-label">
                        Full name
                        <input id="{{ $prefix }}-name" name="name" value="{{ old('name', $buyer?->name) }}" type="text" autocomplete="name" required maxlength="120" class="storefront-input">
                    </label>
                    <label for="{{ $prefix }}-company" class="storefront-field-label">
                        <span>Company <span class="font-normal text-slate-600">(optional)</span></span>
                        <input id="{{ $prefix }}-company" name="company" value="{{ old('company') }}" type="text" autocomplete="organization" maxlength="160" class="storefront-input">
                    </label>
                    <label for="{{ $prefix }}-email" class="storefront-field-label">
                        Work email
                        <input id="{{ $prefix }}-email" name="email" value="{{ $buyer?->email ?? old('email') }}" @readonly($buyer !== null) type="email" autocomplete="email" required maxlength="255" aria-describedby="{{ $prefix }}-email-help" class="storefront-input">
                        <span id="{{ $prefix }}-email-help" class="text-xs font-normal text-slate-600">{{ $buyer?->hasVerifiedEmail() ? 'Your email is verified.' : 'We send a 6-digit code to confirm it.' }}</span>
                    </label>
                    <label for="{{ $prefix }}-phone" class="storefront-field-label">
                        Mobile number
                        <span class="flex min-w-0">
                            <span aria-hidden="true" class="inline-flex min-h-11 items-center rounded-l-lg border border-r-0 border-slate-300 bg-slate-50 px-3 text-sm text-slate-600">+91</span>
                            <input id="{{ $prefix }}-phone" name="phone" value="{{ old('phone', preg_replace('/^\+91\s*/', '', $buyer?->phone ?? '')) }}" type="tel" autocomplete="tel-national" inputmode="tel" required maxlength="15" pattern="[0-9 ]{10,15}" class="storefront-input rounded-l-none">
                        </span>
                    </label>
                    <label for="{{ $prefix }}-gstin" class="storefront-field-label">
                        GSTIN (optional)
                        <input id="{{ $prefix }}-gstin" name="gstin" value="{{ old('gstin') }}" maxlength="15" class="storefront-input">
                    </label>
                    <label for="{{ $prefix }}-budget" class="storefront-field-label">
                        Target budget in INR (optional)
                        <input id="{{ $prefix }}-budget" name="budget" value="{{ old('budget') }}" type="number" inputmode="decimal" min="0" max="999999999999.99" step="0.01" class="storefront-input">
                    </label>
                </div>
            </div>

            @if ($siteKey)
                <div data-quote-turnstile data-sitekey="{{ $siteKey }}"></div>
                <noscript><p class="text-sm text-slate-700">Enable JavaScript to complete the verification check.</p></noscript>
            @endif
            <div @class([
                'flex flex-col gap-2.5 border-t border-slate-200 pt-4 sm:flex-row sm:items-center sm:justify-between',
                'storefront-quote-actions' => $inDialog,
                'pb-6' => ! $inDialog,
            ])>
                @unless ($canSubmit)
                    <p class="text-sm text-slate-700">Quotation requests are available to buyers and guests.</p>
                @endunless
                <button type="submit" @disabled(! $canSubmit) class="inline-flex min-h-11 shrink-0 items-center justify-center gap-2 rounded-xl bg-brand-700 px-5 text-sm font-semibold text-white hover:bg-brand-800 disabled:cursor-default disabled:opacity-60">
                    {{ $buyer?->hasVerifiedEmail() ? 'Submit request' : 'Continue to verification' }}
                    @svg('heroicon-o-arrow-right', 'size-4', ['aria-hidden' => 'true'])
                </button>
            </div>
        </form>
    </div>
</div>

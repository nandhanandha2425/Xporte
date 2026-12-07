@use('App\Support\Storefront\Formats')
@php
    /**
     * Get Quote form, shown in the quote dialog (desktop popup, full-screen sheet on mobile) and on the Request a
     * Quotation page. Design preview for the Phase 4 checkpoint: fields have no names and nothing is sent; Phase 5
     * connects submission, email codes and spam controls (docs/plan.md §8.3).
     */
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

        <ol class="mt-4 hidden space-y-2.5 border-t border-slate-200 pt-4 text-sm leading-snug text-slate-600 sm:block">
            <li class="flex gap-2.5"><span aria-hidden="true" class="grid size-5 shrink-0 place-items-center rounded-full bg-white text-xs font-semibold text-slate-700 ring-1 ring-slate-200">1</span> Confirm your email with a one-time code.</li>
            <li class="flex gap-2.5"><span aria-hidden="true" class="grid size-5 shrink-0 place-items-center rounded-full bg-white text-xs font-semibold text-slate-700 ring-1 ring-slate-200">2</span> Our team checks prices and terms with suppliers.</li>
            <li class="flex gap-2.5"><span aria-hidden="true" class="grid size-5 shrink-0 place-items-center rounded-full bg-white text-xs font-semibold text-slate-700 ring-1 ring-slate-200">3</span> You receive a quotation PDF to accept or discuss.</li>
        </ol>
        <p class="mt-4 hidden items-start gap-2 border-t border-slate-200 pt-4 text-xs leading-relaxed text-slate-600 sm:flex">
            @svg('heroicon-o-lock-closed', 'mt-px size-4 shrink-0 text-slate-500', ['aria-hidden' => 'true'])
            Your contact details are shared only with the marketplace team, never with suppliers.
        </p>
    </aside>

    <div class="min-w-0 px-5 pt-5 sm:px-7 sm:pt-6">
        <form method="POST" action="{{ route('storefront.quote') }}" data-quote-preview-form aria-describedby="{{ $prefix }}-preview-note" class="space-y-5">
            <fieldset>
                <legend class="text-base font-semibold text-slate-950">Request details</legend>

                @if (count($offerings) > 1)
                    <div class="mt-3" role="radiogroup" aria-labelledby="{{ $prefix }}-type-label">
                        <p id="{{ $prefix }}-type-label" class="text-sm font-medium text-slate-800">Sourcing type</p>
                        <div @class(['mt-1.5 grid gap-2', 'grid-cols-2' => count($offerings) === 2, 'sm:grid-cols-3' => count($offerings) >= 3])>
                            @foreach ($offerings as $option)
                                <label class="storefront-choice">
                                    <input type="radio" name="{{ $prefix }}-offering" value="{{ $option->type->value }}" @checked($offering?->type === $option->type)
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
                            <input id="{{ $prefix }}-product" required maxlength="200" placeholder="e.g. Recycled shipping boxes" class="storefront-input">
                        </label>
                    @endif
                    <label for="{{ $prefix }}-quantity" class="storefront-field-label">
                        <span>Quantity @if ($product)<span class="font-normal text-slate-600">({{ Formats::unit($product->unit, 2) }})</span>@endif</span>
                        <input id="{{ $prefix }}-quantity" required type="number" inputmode="numeric" min="{{ $offering?->moq ?? 1 }}" max="2000000000" data-quote-quantity
                            placeholder="{{ $offering ? 'Minimum '.Formats::number($offering->moq) : 'e.g. 500' }}" class="storefront-input">
                    </label>
                    <label for="{{ $prefix }}-needed-by" class="storefront-field-label">
                        <span>Needed by <span class="font-normal text-slate-600">(optional)</span></span>
                        <input id="{{ $prefix }}-needed-by" type="date" min="{{ now()->toDateString() }}" class="storefront-input">
                    </label>
                    @foreach ($product?->variants ?? [] as $index => $variant)
                        <label for="{{ $prefix }}-variant-{{ $index }}" class="storefront-field-label">
                            {{ $variant['label'] }}
                            <select id="{{ $prefix }}-variant-{{ $index }}" class="storefront-input">
                                <option value="">Any or mixed</option>
                                @foreach ($variant['options'] as $choice)
                                    <option>{{ $choice }}</option>
                                @endforeach
                            </select>
                        </label>
                    @endforeach
                    <label for="{{ $prefix }}-destination" class="storefront-field-label sm:col-span-2">
                        Delivery state or UT
                        <select id="{{ $prefix }}-destination" required class="storefront-input">
                            <option value="">Choose state or UT</option>
                            @foreach (\App\Support\Tax\IndianStates::options() as $code => $label)
                                <option value="{{ $code }}">{{ $label }}</option>
                            @endforeach
                            <option value="outside-india">Outside India</option>
                        </select>
                    </label>
                    <label for="{{ $prefix }}-specifications" class="storefront-field-label sm:col-span-2">
                        <span>Requirements <span class="font-normal text-slate-600">(optional)</span></span>
                        <textarea id="{{ $prefix }}-specifications" maxlength="4000" rows="3" placeholder="Specifications, packaging, branding or delivery details" class="storefront-input resize-y"></textarea>
                    </label>
                    <label for="{{ $prefix }}-attachment" class="storefront-field-label sm:col-span-2">
                        <span>Reference file <span class="font-normal text-slate-600">(optional)</span></span>
                        <input type="file" id="{{ $prefix }}-attachment" accept=".pdf,.docx,.xlsx,.png,.jpg,.jpeg,.webp" aria-describedby="{{ $prefix }}-file-help" class="storefront-file-input">
                        <span id="{{ $prefix }}-file-help" class="text-xs font-normal text-slate-600">PDF, DOCX, XLSX or image, up to 10 MB</span>
                    </label>
                </div>
            </fieldset>

            <div role="group" aria-labelledby="{{ $prefix }}-contact-heading" class="border-t border-slate-200 pt-4">
                <p id="{{ $prefix }}-contact-heading" class="text-base font-semibold text-slate-950">Your contact details</p>
                <div class="mt-3 grid gap-3.5 sm:grid-cols-2">
                    <label for="{{ $prefix }}-name" class="storefront-field-label">
                        Full name
                        <input id="{{ $prefix }}-name" type="text" autocomplete="name" required maxlength="120" class="storefront-input">
                    </label>
                    <label for="{{ $prefix }}-company" class="storefront-field-label">
                        <span>Company <span class="font-normal text-slate-600">(optional)</span></span>
                        <input id="{{ $prefix }}-company" type="text" autocomplete="organization" maxlength="160" class="storefront-input">
                    </label>
                    <label for="{{ $prefix }}-email" class="storefront-field-label">
                        Work email
                        <input id="{{ $prefix }}-email" type="email" autocomplete="email" required maxlength="255" aria-describedby="{{ $prefix }}-email-help" class="storefront-input">
                        <span id="{{ $prefix }}-email-help" class="text-xs font-normal text-slate-600">We send a 6-digit code to confirm it.</span>
                    </label>
                    <label for="{{ $prefix }}-phone" class="storefront-field-label">
                        Mobile number
                        <span class="flex min-w-0">
                            <span aria-hidden="true" class="inline-flex min-h-11 items-center rounded-l-lg border border-r-0 border-slate-300 bg-slate-50 px-3 text-sm text-slate-600">+91</span>
                            <input id="{{ $prefix }}-phone" type="tel" autocomplete="tel-national" inputmode="tel" required maxlength="15" pattern="[0-9 ]{10,15}" class="storefront-input rounded-l-none">
                        </span>
                    </label>
                </div>
            </div>

            <div @class([
                'flex flex-col gap-2.5 border-t border-slate-200 pt-4 sm:flex-row sm:items-center sm:justify-between',
                'storefront-quote-actions' => $inDialog,
                'pb-6' => ! $inDialog,
            ])>
                <p id="{{ $prefix }}-preview-note" class="max-w-xs text-xs leading-relaxed text-slate-600">Design preview: nothing is sent yet. Entries and files stay on this page.</p>
                <button type="submit" disabled class="inline-flex min-h-11 shrink-0 items-center justify-center gap-2 rounded-xl bg-brand-700 px-5 text-sm font-semibold text-white hover:bg-brand-800 disabled:cursor-default disabled:opacity-60">
                    Review request
                    @svg('heroicon-o-arrow-right', 'size-4', ['aria-hidden' => 'true'])
                </button>
            </div>
        </form>

        <section hidden data-quote-preview-result tabindex="-1" class="mb-6 rounded-xl border border-emerald-200 bg-emerald-50 p-4">
            <h2 class="font-semibold text-slate-950">Request details reviewed</h2>
            <p class="mt-1 text-sm text-slate-700">This design preview keeps your entries on this page.</p>
            <button type="button" data-quote-preview-edit class="mt-3 rounded text-sm font-semibold text-brand-800 underline underline-offset-4">Edit details</button>
        </section>
    </div>
</div>

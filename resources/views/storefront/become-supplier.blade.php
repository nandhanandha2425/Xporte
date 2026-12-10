@php
    /** @var list<array{question: string, answer: string}> $faqs */
    $siteName = app(\App\Settings\GeneralSettings::class)->site_name ?: config('app.name');
    $user = auth()->user();
    $breadcrumbs = [['Home', route('home')], ['Become a supplier', null]];
    [$primaryHref, $primaryLabel] = $user?->isVendor()
        ? [url('/vendor'), 'Go to Supplier Centre']
        : [route('filament.vendor.auth.register'), 'Register as a supplier'];

    $benefits = [
        ['heroicon-o-squares-plus', 'Three ways to sell', 'Offer Ready to Ship stock, Pre-Order production and Custom Manufacturing, each with its own price, minimum order and lead time.'],
        ['heroicon-o-inbox-arrow-down', 'Qualified quotation requests', 'Our team reviews each buyer request and sends you a clear brief with a response deadline.'],
        ['heroicon-o-banknotes', 'You set your prices', 'Respond with your own prices and terms. We prepare the offer for the buyer and handle the follow-up.'],
        ['heroicon-o-check-badge', 'A verified badge', 'Verified suppliers carry a badge on their profile and products, so buyers can compare with confidence.'],
    ];
    $steps = [
        ['Register', 'Create your supplier account and add your business details and documents.'],
        ['Get approved', 'Our team reviews your application and lets you know the outcome by email.'],
        ['List products', 'Add products with their sourcing options. Each product is reviewed before it is published.'],
        ['Respond to briefs', 'Send your prices before the deadline. We send the buyer one offer and keep you updated.'],
    ];
    $shown = ['Company name and logo', 'Description and company video', 'Business type and years in business', 'Categories you serve', 'Verified badge'];
    $hidden = ['Phone and WhatsApp numbers', 'Email addresses', 'Business address', 'GSTIN and documents'];
@endphp

<x-layouts::app title="Become a supplier">
    <x-slot:meta>
        <x-storefront.seo
            title="Become a supplier"
            :description="'Sell to business buyers on '.$siteName.'. List Ready to Ship, Pre-Order and Custom Manufacturing products and receive qualified quotation requests.'"
            :canonical="route('storefront.become-supplier')"
            :breadcrumbs="$breadcrumbs"
        />
    </x-slot:meta>

    <section aria-labelledby="supplier-heading" class="border-b border-slate-200/80 bg-[#f5f7fa]">
        <div class="mx-auto max-w-7xl px-4 py-8 sm:px-6 sm:py-12 lg:px-8 lg:py-16">
            <x-storefront.breadcrumbs :items="$breadcrumbs" class="mb-6" />
            <div class="max-w-2xl">
                <p class="mb-3 text-xs font-bold tracking-[0.14em] text-brand-700 uppercase">For suppliers</p>
                <h1 id="supplier-heading" class="text-4xl leading-[1.08] font-semibold tracking-[-0.04em] text-slate-950 sm:text-5xl">Grow your B2B sales without chasing leads</h1>
                <p class="mt-4 text-base leading-relaxed text-slate-600 sm:text-lg">List your products once. Our team brings you quotation requests from business buyers and handles every conversation with them.</p>
                <div class="mt-6 flex flex-wrap items-center gap-2.5 sm:mt-8 sm:gap-3">
                    <a href="{{ $primaryHref }}" class="inline-flex min-h-11 items-center justify-center gap-2 rounded-xl bg-brand-700 px-5 py-3 text-sm font-semibold text-white transition hover:bg-brand-800 motion-reduce:transition-none">
                        {{ $primaryLabel }}
                        @svg('heroicon-o-arrow-right', 'size-4 shrink-0', ['aria-hidden' => 'true'])
                    </a>
                    @unless ($user?->isVendor())
                        <a href="{{ route('filament.vendor.auth.login') }}" class="inline-flex min-h-11 items-center justify-center rounded-xl border border-slate-300 bg-white px-5 py-3 text-sm font-semibold text-slate-900 transition hover:border-slate-500 motion-reduce:transition-none">Supplier sign in</a>
                    @endunless
                </div>
            </div>
        </div>
    </section>

    <section aria-labelledby="benefits-heading" class="mx-auto max-w-7xl px-4 pt-9 sm:px-6 sm:pt-12 lg:px-8">
        <h2 id="benefits-heading" class="text-2xl font-semibold tracking-tight text-slate-950 sm:text-3xl">Why sell with us</h2>
        <ul class="mt-5 grid gap-3 sm:grid-cols-2 sm:gap-4 lg:grid-cols-4">
            @foreach ($benefits as [$icon, $title, $text])
                <li class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                    <span class="grid size-11 place-items-center rounded-xl bg-brand-50 text-brand-700">
                        @svg($icon, 'size-6', ['aria-hidden' => 'true'])
                    </span>
                    <h3 class="mt-4 font-semibold text-slate-950">{{ $title }}</h3>
                    <p class="mt-1.5 text-sm leading-relaxed text-slate-600">{{ $text }}</p>
                </li>
            @endforeach
        </ul>
    </section>

    <section aria-labelledby="steps-heading" class="mx-auto max-w-7xl px-4 pt-9 sm:px-6 sm:pt-12 lg:px-8">
        <h2 id="steps-heading" class="text-2xl font-semibold tracking-tight text-slate-950 sm:text-3xl">How it works</h2>
        <ol class="mt-5 grid gap-3 sm:grid-cols-2 sm:gap-4 lg:grid-cols-4">
            @foreach ($steps as [$title, $text])
                <li class="flex gap-3.5 rounded-2xl border border-slate-200 bg-white p-5">
                    <span aria-hidden="true" class="grid size-9 shrink-0 place-items-center rounded-full bg-slate-900 text-sm font-bold text-white">{{ $loop->iteration }}</span>
                    <div>
                        <h3 class="font-semibold text-slate-950"><span class="sr-only">Step {{ $loop->iteration }}: </span>{{ $title }}</h3>
                        <p class="mt-1 text-sm leading-relaxed text-slate-600">{{ $text }}</p>
                    </div>
                </li>
            @endforeach
        </ol>
    </section>

    <section aria-labelledby="privacy-heading" class="mx-auto max-w-7xl px-4 pt-9 sm:px-6 sm:pt-12 lg:px-8">
        <div class="rounded-2xl border border-slate-200 bg-white p-5 sm:p-8">
            <h2 id="privacy-heading" class="text-2xl font-semibold tracking-tight text-slate-950 sm:text-3xl">Your details stay private</h2>
            <p class="mt-2 max-w-3xl text-sm leading-relaxed text-slate-600 sm:text-base">Buyers deal with our team, never with you directly, so your contact details are never shown on the website or shared with buyers.</p>
            <div class="mt-6 grid gap-6 sm:grid-cols-2">
                <div>
                    <h3 class="text-sm font-semibold text-slate-900">Buyers see</h3>
                    <ul class="mt-3 grid gap-2.5">
                        @foreach ($shown as $item)
                            <li class="flex items-start gap-2.5 text-sm text-slate-700">
                                @svg('heroicon-o-check-circle', 'mt-px size-5 shrink-0 text-emerald-700', ['aria-hidden' => 'true'])
                                {{ $item }}
                            </li>
                        @endforeach
                    </ul>
                </div>
                <div>
                    <h3 class="text-sm font-semibold text-slate-900">Buyers never see</h3>
                    <ul class="mt-3 grid gap-2.5">
                        @foreach ($hidden as $item)
                            <li class="flex items-start gap-2.5 text-sm text-slate-700">
                                @svg('heroicon-o-lock-closed', 'mt-px size-5 shrink-0 text-slate-500', ['aria-hidden' => 'true'])
                                {{ $item }}
                            </li>
                        @endforeach
                    </ul>
                </div>
            </div>
        </div>
    </section>

    @if ($faqs !== [])
        <section aria-labelledby="supplier-faq-heading" class="mx-auto max-w-7xl px-4 pt-9 sm:px-6 sm:pt-12 lg:px-8">
            <h2 id="supplier-faq-heading" class="text-2xl font-semibold tracking-tight text-slate-950 sm:text-3xl">Supplier questions</h2>
            <div class="mt-5 divide-y divide-slate-200 rounded-2xl border border-slate-200 bg-white">
                @foreach ($faqs as $faq)
                    <details class="group">
                        <summary class="flex min-h-14 cursor-pointer list-none items-center justify-between gap-4 px-4 py-3 font-semibold text-slate-900 hover:text-brand-800 sm:px-5 [&::-webkit-details-marker]:hidden">
                            <span class="min-w-0 break-words">{{ $faq['question'] }}</span>
                            @svg('heroicon-o-chevron-down', 'size-5 shrink-0 text-slate-500 transition-transform group-open:rotate-180 motion-reduce:transition-none', ['aria-hidden' => 'true'])
                        </summary>
                        <p class="px-4 pb-4 text-sm leading-relaxed break-words whitespace-pre-line text-slate-700 sm:px-5">{{ $faq['answer'] }}</p>
                    </details>
                @endforeach
            </div>
        </section>
    @endif

    <section aria-labelledby="supplier-cta-heading" class="mx-auto max-w-7xl px-4 py-9 sm:px-6 sm:py-12 lg:px-8">
        <div class="flex flex-col gap-4 rounded-2xl bg-slate-900 p-6 text-white sm:flex-row sm:items-center sm:justify-between sm:p-8">
            <div>
                <h2 id="supplier-cta-heading" class="text-xl font-semibold tracking-tight sm:text-2xl">Ready to list your products?</h2>
                <p class="mt-1 text-sm leading-relaxed text-slate-300">Registration has four short steps, and our team reviews every application.</p>
            </div>
            <a href="{{ $primaryHref }}" class="inline-flex min-h-11 shrink-0 items-center justify-center gap-2 rounded-xl bg-white px-5 text-sm font-semibold text-slate-950 transition hover:bg-slate-100 motion-reduce:transition-none">
                {{ $primaryLabel }}
                @svg('heroicon-o-arrow-right', 'size-4 shrink-0', ['aria-hidden' => 'true'])
            </a>
        </div>
    </section>
</x-layouts::app>

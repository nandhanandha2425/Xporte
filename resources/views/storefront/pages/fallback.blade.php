@php
    /**
     * About, terms and privacy before an admin has published them. About describes how the marketplace works; terms
     * and privacy say they are being prepared, and are kept out of search results until the real text is published.
     */
    $siteName = app(\App\Settings\GeneralSettings::class)->site_name ?: config('app.name');
    $title = match ($slug) {
        'about' => 'About us',
        'terms' => 'Terms of use',
        default => 'Privacy policy',
    };
    $breadcrumbs = [['Home', route('home')], [$title, null]];
    $description = $slug === 'about'
        ? $siteName.' is a B2B sourcing marketplace. Find ready-to-ship stock, pre-order production and white label products, and let one team manage your quotation.'
        : 'The '.Str::lower($title).' for '.$siteName.'.';
@endphp

<x-layouts::app :title="$title">
    <x-slot:meta>
        <x-storefront.seo :title="$title" :description="$description" :canonical="route(\App\Http\Controllers\Storefront\ContentPageController::FIXED[$slug])" :indexable="$slug === 'about'" :breadcrumbs="$breadcrumbs" />
    </x-slot:meta>

    <div class="border-b border-slate-200 bg-white">
        <div class="mx-auto max-w-7xl px-4 py-6 sm:px-6 sm:py-8 lg:px-8">
            <x-storefront.breadcrumbs :items="$breadcrumbs" class="mb-4" />
            <h1 class="text-3xl font-bold tracking-tight text-slate-950 sm:text-4xl">{{ $title }}</h1>
        </div>
    </div>

    <div class="mx-auto grid max-w-7xl gap-6 px-4 py-6 sm:px-6 sm:py-10 lg:grid-cols-[minmax(0,1fr)_16rem] lg:gap-10 lg:px-8">
        <article class="storefront-prose min-w-0 rounded-2xl border border-slate-200 bg-white p-5 sm:p-8">
            @if ($slug === 'about')
                <p class="lead">{{ $siteName }} is a B2B sourcing marketplace. Businesses come here to find ready-to-ship stock, reserve pre-order production and develop white label products, and one marketplace team looks after each quotation from request to offer.</p>
                <h2>How quotations work</h2>
                <ol>
                    <li>You send one request for the products and quantities you need.</li>
                    <li>Our team reviews it and asks suitable suppliers for their best terms.</li>
                    <li>You receive one clear offer from us, with prices, taxes and delivery terms.</li>
                </ol>
                <p>You deal with our team throughout. Your contact details are not passed to suppliers, and supplier contact details are not shown on the website.</p>
                <h2>Our suppliers</h2>
                <p>Every supplier is reviewed before they can list products, and every product is checked before it is published. Supplier profiles show the company name, business type, years in business and the categories they serve. Look for the verified badge when comparing suppliers.</p>
                <h2>Sourcing options</h2>
                <ul>
                    @foreach (\App\Enums\OfferingType::cases() as $type)
                        <li><a href="{{ route('storefront.offerings.show', ['offering' => $type->slug()]) }}" wire:navigate><strong>{{ $type->getLabel() }}</strong></a>: {{ $type->summary() }}</li>
                    @endforeach
                </ul>
                <p><a href="{{ route('storefront.products.index') }}" wire:navigate>Browse products</a> or <a href="{{ route('storefront.contact') }}" wire:navigate>contact us</a> with any question.</p>
            @else
                <p class="lead">We are preparing our {{ Str::lower($title) }} and will publish {{ $slug === 'terms' ? 'them' : 'it' }} on this page.</p>
                <p>If you have a question about {{ $slug === 'terms' ? 'the terms that apply to quotations and your account' : 'how we handle your information' }} in the meantime, please <a href="{{ route('storefront.contact') }}" wire:navigate>contact us</a>.</p>
            @endif
        </article>
        <x-storefront.info-links class="lg:self-start" />
    </div>
</x-layouts::app>

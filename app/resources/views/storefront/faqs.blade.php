@php
    /** @var list<array{topic: string, anchor: string, faqs: list<array{question: string, answer: string}>}> $groups */
    $breadcrumbs = [['Home', route('home')], ['FAQs', null]];
    $questions = array_merge([], ...array_column($groups, 'faqs'));
    $structuredData = $questions === [] ? [] : [[
        '@context' => 'https://schema.org',
        '@type' => 'FAQPage',
        'mainEntity' => array_map(fn (array $faq): array => [
            '@type' => 'Question',
            'name' => $faq['question'],
            'acceptedAnswer' => ['@type' => 'Answer', 'text' => $faq['answer']],
        ], $questions),
    ]];
@endphp

<x-layouts::app title="Frequently asked questions">
    <x-slot:meta>
        <x-storefront.seo
            title="Frequently asked questions"
            description="Answers about sourcing on the marketplace: quotations, minimum orders, sourcing types, suppliers and your account."
            :canonical="route('storefront.faqs')"
            :breadcrumbs="$breadcrumbs"
            :structured-data="$structuredData"
        />
    </x-slot:meta>

    <div class="border-b border-slate-200 bg-white">
        <div class="mx-auto max-w-7xl px-4 py-6 sm:px-6 sm:py-8 lg:px-8">
            <x-storefront.breadcrumbs :items="$breadcrumbs" class="mb-4" />
            <h1 class="text-3xl font-bold tracking-tight text-slate-950 sm:text-4xl">Frequently asked questions</h1>
            <p class="mt-2 max-w-3xl text-sm leading-6 text-slate-600 sm:text-base">Quick answers about quotations, sourcing types, suppliers and your account.</p>
            @if (count($groups) > 1)
                <ul aria-label="Topics" class="mt-5 flex flex-wrap gap-2">
                    @foreach ($groups as $group)
                        <li><a href="#{{ $group['anchor'] }}" class="inline-flex min-h-9 items-center rounded-full border border-slate-200 bg-white px-3.5 text-sm font-medium text-slate-700 transition-colors hover:border-brand-200 hover:bg-brand-50 hover:text-brand-800 motion-reduce:transition-none">{{ $group['topic'] }}</a></li>
                    @endforeach
                </ul>
            @endif
        </div>
    </div>

    <div class="mx-auto grid max-w-7xl gap-6 px-4 py-6 sm:px-6 sm:py-10 lg:grid-cols-[minmax(0,1fr)_16rem] lg:gap-10 lg:px-8">
        <div class="min-w-0">
            @forelse ($groups as $group)
                <section aria-labelledby="{{ $group['anchor'] }}" @class(['mt-8' => ! $loop->first])>
                    <h2 id="{{ $group['anchor'] }}" class="scroll-mt-6 text-lg font-bold tracking-tight text-slate-950">{{ $group['topic'] }}</h2>
                    <div class="mt-3 divide-y divide-slate-200 rounded-2xl border border-slate-200 bg-white">
                        @foreach ($group['faqs'] as $faq)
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
            @empty
                <div class="grid min-h-60 place-items-center rounded-xl border border-slate-200 bg-white px-5 py-12 text-center">
                    <div class="max-w-sm">
                        <h2 class="text-lg font-bold tracking-tight text-slate-950">No questions published yet</h2>
                        <p class="mt-2 text-sm leading-6 text-slate-600">Send us your question and our team will reply by email.</p>
                    </div>
                </div>
            @endforelse

            <section aria-labelledby="faq-contact" class="mt-8 flex flex-col gap-4 rounded-2xl border border-slate-200 bg-[#f5f7fa] p-5 sm:flex-row sm:items-center sm:justify-between sm:p-6">
                <div>
                    <h2 id="faq-contact" class="font-semibold text-slate-950">Still have a question?</h2>
                    <p class="mt-1 text-sm leading-relaxed text-slate-600">Send us a message and our team will get back to you by email.</p>
                </div>
                <a href="{{ route('storefront.contact') }}" class="inline-flex min-h-11 shrink-0 items-center justify-center rounded-xl bg-brand-700 px-5 text-sm font-semibold text-white transition hover:bg-brand-800 motion-reduce:transition-none" wire:navigate>Contact us</a>
            </section>
        </div>
        <x-storefront.info-links class="lg:self-start" />
    </div>
</x-layouts::app>

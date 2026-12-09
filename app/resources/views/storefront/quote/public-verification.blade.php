<x-layouts::app title="Verify quotation">
    <section class="mx-auto max-w-2xl px-4 py-14 sm:px-6">
        <h1 class="text-3xl font-semibold">Quotation verified</h1>
        <p class="mt-3 text-slate-700">The marketplace issued quotation {{ $offer['number'] }}.</p>
        <dl class="my-6 grid grid-cols-2 gap-3 rounded-2xl border border-slate-200 p-5">
            <dt>Status</dt><dd class="font-medium">{{ $offer['status'] }}</dd>
            <dt>Valid through</dt><dd class="font-medium">{{ $offer['valid_until'] }}</dd>
        </dl>
    </section>
</x-layouts::app>

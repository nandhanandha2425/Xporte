<x-layouts::app title="Your quotation request">
    <div class="mx-auto max-w-2xl px-4 py-8 sm:px-6 sm:py-14">
        <div class="rounded-2xl border border-slate-200 bg-white shadow-sm">
            @include('storefront.quote.'.$step)
        </div>
    </div>
</x-layouts::app>

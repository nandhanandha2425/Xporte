<div class="space-y-5">
    <dl class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
        @foreach ($counts as $label => $count)
            <div class="rounded-xl border border-gray-200 p-3 dark:border-gray-700">
                <dt class="text-sm text-gray-600 dark:text-gray-400">{{ ucfirst($label) }}</dt>
                <dd class="text-xl font-semibold">{{ $count }}</dd>
            </div>
        @endforeach
    </dl>
    <dl class="grid grid-cols-1 gap-4 rounded-xl border border-gray-200 p-4 sm:grid-cols-3 dark:border-gray-700">
        <div>
            <dt class="text-sm text-gray-600 dark:text-gray-400">Status</dt>
            <dd>{{ $quotation->status->getLabel() }}</dd>
        </div>
        <div>
            <dt class="text-sm text-gray-600 dark:text-gray-400">Delivery city</dt>
            <dd>{{ $quotation->delivery_city ?? 'Unspecified' }}</dd>
        </div>
        <div>
            <dt class="text-sm text-gray-600 dark:text-gray-400">Needed by</dt>
            <dd>{{ $quotation->expected_by?->toFormattedDateString() ?? 'Flexible' }}</dd>
        </div>
    </dl>
    <section class="space-y-2" aria-label="Requested items">
        <h2 class="text-base font-semibold">Requested items</h2>
        <ul class="list-disc space-y-1 pl-5 text-sm">
            @foreach ($quotation->items()->orderBy('sort_order')->get() as $item)
                <li>{{ $item->product_name }} · {{ $item->quantity }} {{ $item->unit }}{{ $item->offering_type ? ' · '.$item->offering_type->getLabel() : '' }}</li>
            @endforeach
        </ul>
    </section>
</div>

<div class="space-y-6">
    <dl class="grid grid-cols-1 gap-4 rounded-xl border border-gray-200 p-4 sm:grid-cols-3 dark:border-gray-700">
        <div>
            <dt class="text-sm text-gray-600 dark:text-gray-400">Status</dt>
            <dd>{{ $brief->status === \App\Enums\VendorRequestStatus::Pending && $brief->respond_by->isPast() ? 'Overdue' : $brief->status->getLabel() }}</dd>
        </div>
        <div>
            <dt class="text-sm text-gray-600 dark:text-gray-400">Response deadline</dt>
            <dd><time datetime="{{ $brief->respond_by->toAtomString() }}">{{ $brief->respond_by->toDayDateTimeString() }}</time></dd>
            <dd class="text-sm text-gray-600 dark:text-gray-400">{{ $brief->respond_by->diffForHumans() }}</dd>
        </div>
        <div>
            <dt class="text-sm text-gray-600 dark:text-gray-400">Delivery</dt>
            <dd>{{ implode(', ', array_filter([$brief->delivery_city, $brief->delivery_state_code, $brief->delivery_country_code])) }}</dd>
            @if ($brief->expected_by)
                <dd class="text-sm text-gray-600 dark:text-gray-400">Needed by {{ $brief->expected_by->toFormattedDateString() }}</dd>
            @endif
        </div>
        @if ($brief->shared_budget !== null)
            <div>
                <dt class="text-sm text-gray-600 dark:text-gray-400">Target budget</dt>
                <dd>{{ $brief->currency }} {{ $brief->shared_budget }}</dd>
            </div>
        @endif
    </dl>
    <section class="space-y-3 rounded-xl border border-gray-200 p-4 dark:border-gray-700" aria-label="Sourcing brief">
        <h2 class="text-base font-semibold">Sourcing brief</h2>
        <p class="whitespace-pre-wrap text-sm">{{ $brief->brief }}</p>
        <ul class="list-disc space-y-1 pl-5 text-sm">
            @foreach ($items as $item)
                <li>{{ $item->product_name }} · {{ $item->quantity }} {{ $item->unit }}{{ $item->offering_type ? ' · '.$item->offering_type->getLabel() : '' }}</li>
            @endforeach
        </ul>
    </section>
    @if ($response)
        <section class="space-y-3 rounded-xl border border-gray-200 p-4 dark:border-gray-700" aria-label="Your response">
            <h2 class="text-base font-semibold">Your response</h2>
            @include('filament.quotations.response', ['response' => $response, 'currency' => $brief->currency])
        </section>
    @endif
</div>

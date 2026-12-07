<div class="space-y-3 text-sm">
    <dl class="grid gap-2 sm:grid-cols-3">
        <div>
            <dt class="text-gray-600 dark:text-gray-400">Status</dt>
            <dd>{{ $request->status === \App\Enums\VendorRequestStatus::Pending && $request->respond_by->isPast() ? 'Overdue' : $request->status->getLabel() }}{{ $request->responded_late ? ' · Late response' : '' }}</dd>
        </div>
        <div>
            <dt class="text-gray-600 dark:text-gray-400">Response deadline</dt>
            <dd><time datetime="{{ $request->respond_by->toAtomString() }}">{{ $request->respond_by->toDayDateTimeString() }}</time></dd>
        </div>
        <div>
            <dt class="text-gray-600 dark:text-gray-400">Shared budget</dt>
            <dd>{{ $request->share_budget ? $currency.' '.$request->shared_budget : 'Private' }}</dd>
        </div>
    </dl>
    <p class="whitespace-pre-wrap">{{ $request->brief }}</p>
    @if ($response)
        @include('filament.quotations.response', ['response' => $response, 'currency' => $currency])
    @endif
</div>

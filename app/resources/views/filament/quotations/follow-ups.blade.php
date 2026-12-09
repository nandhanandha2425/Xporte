<div class="space-y-3 text-sm">
    @forelse ($followUps as $followUp)
        <article class="space-y-1 border-t border-gray-200 pt-3 dark:border-gray-700">
            <h3 class="font-medium">{{ $followUp->channel->getLabel() }} · {{ $followUp->owner?->name ?? 'Unassigned' }}</h3>
            <p class="text-gray-600 dark:text-gray-400">
                {{ $followUp->due_at->toDayDateTimeString() }}
                · {{ $followUp->completed_at ? 'Completed' : ($followUp->due_at->isPast() ? 'Overdue' : 'Scheduled') }}
            </p>
            @if ($followUp->note)
                <p class="whitespace-pre-wrap">{{ $followUp->note }}</p>
            @endif
            @if ($followUp->outcome)
                <p class="whitespace-pre-wrap">{{ $followUp->outcome }}</p>
            @endif
        </article>
    @empty
        <p class="text-gray-600 dark:text-gray-400">No follow-ups yet.</p>
    @endforelse
</div>

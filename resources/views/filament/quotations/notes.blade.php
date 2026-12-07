<div class="space-y-3 text-sm">
    @forelse ($notes as $note)
        <article class="space-y-1 border-t border-gray-200 pt-3 dark:border-gray-700">
            <h3 class="font-medium">{{ $note->author?->name ?? 'Staff' }} · {{ $note->created_at->toDayDateTimeString() }}{{ $note->is_pinned ? ' · Pinned' : '' }}</h3>
            <p class="whitespace-pre-wrap">{{ $note->body }}</p>
        </article>
    @empty
        <p class="text-gray-600 dark:text-gray-400">No internal notes yet.</p>
    @endforelse
</div>

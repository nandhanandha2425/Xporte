<div class="space-y-3 text-sm">
    @forelse ($messages as $message)
        <article class="space-y-1 border-t border-gray-200 pt-3 dark:border-gray-700">
            <h3 class="font-medium">{{ $message->sender_role === 'vendor' ? 'You' : 'Marketplace team' }}</h3>
            <p class="text-gray-600 dark:text-gray-400">
                {{ ($message->sent_at ?? $message->created_at)->toDayDateTimeString() }}
                @if ($message->sent_at === null)
                    · Under review
                @endif
            </p>
            <p class="whitespace-pre-wrap break-words">{{ $message->body }}</p>
        </article>
    @empty
        <p class="text-gray-600 dark:text-gray-400">No messages yet.</p>
    @endforelse
</div>

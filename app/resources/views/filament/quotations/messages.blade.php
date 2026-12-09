<div class="space-y-3 text-sm">
    @forelse ($messages as $message)
        <article class="space-y-1 border-t border-gray-200 pt-3 dark:border-gray-700">
            <h3 class="font-medium">
                {{ $message->channel->getLabel() }}
                @if ($message->vendor_request_id !== null)
                    · {{ $suppliers->get($message->vendor_request_id)?->vendor?->company_name ?? 'Supplier' }}
                @endif
            </h3>
            <p class="text-gray-600 dark:text-gray-400">
                {{ ucfirst($message->sender_role) }} · {{ ($message->sent_at ?? $message->created_at)->toDayDateTimeString() }}
                @if ($message->relayed_from_id)
                    · Relayed copy
                @endif
                @if ($message->sent_at === null)
                    · {{ $message->moderation_status->getLabel() }}
                @endif
            </p>
            <p class="whitespace-pre-wrap">{{ $message->body }}</p>
        </article>
    @empty
        <p class="text-gray-600 dark:text-gray-400">No messages yet.</p>
    @endforelse
</div>

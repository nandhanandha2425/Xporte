<section id="messages" class="space-y-4 rounded-2xl border border-slate-200 bg-white p-5" aria-labelledby="quotation-messages-heading">
    <h2 id="quotation-messages-heading" class="text-lg font-semibold text-slate-950">Messages with the marketplace team</h2>

    @if (session('quotation_message_status'))
        <p role="status" class="rounded-lg bg-slate-100 p-3 text-sm text-slate-900">{{ session('quotation_message_status') }}</p>
    @endif

    <div class="divide-y divide-slate-200">
        @forelse ($messages as $message)
            <article class="space-y-1 py-3">
                <h3 class="text-sm font-semibold text-slate-900">
                    {{ $message->sender_role === 'customer' ? 'You' : 'Marketplace team' }}
                    <span class="font-normal text-slate-600">· {{ ($message->sent_at ?? $message->created_at)->toDayDateTimeString() }}{{ $message->sent_at === null ? ' · Under review' : '' }}</span>
                </h3>
                <p class="whitespace-pre-wrap break-words text-sm text-slate-800">{{ $message->body }}</p>
            </article>
        @empty
            <p class="text-sm text-slate-700">No messages yet.</p>
        @endforelse
    </div>

    <form method="POST" action="{{ $messageAction ?? route('storefront.quotations.messages.store', ['code' => $quote->code]) }}" class="space-y-2">
        @csrf
        <label for="quotation-message" class="block text-sm font-semibold text-slate-950">Your message</label>
        <textarea id="quotation-message" name="body" required maxlength="6000" rows="4" class="storefront-input" aria-describedby="quotation-message-help">{{ old('body') }}</textarea>
        <p id="quotation-message-help" class="text-sm text-slate-600">Keep contact and payment details out of your message.</p>
        @error('body')
            <p role="alert" class="text-sm text-red-700">{{ $message }}</p>
        @enderror
        <button class="storefront-button-primary min-h-11" type="submit">Send message</button>
    </form>
</section>

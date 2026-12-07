<ul class="divide-y divide-gray-200 dark:divide-gray-700">
    @forelse ($offers as $offer)
        <li class="flex flex-wrap items-center justify-between gap-2 py-2 text-sm">
            <span>{{ $offer->number }} · {{ $offer->status->getLabel() }} · {{ $offer->currency }} {{ $offer->grand_total }}</span>
            @if ($mayDownload && $offer->sent_at && $offer->pdf_media_id)
                <a class="font-medium text-primary-600 underline" href="{{ route('filament.admin.offers.pdf', ['number' => $offer->number]) }}">Download PDF</a>
            @endif
        </li>
    @empty
        <li class="py-2 text-sm text-gray-600 dark:text-gray-300">There are no offers for this quotation.</li>
    @endforelse
</ul>

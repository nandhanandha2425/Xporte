@php
    /** @var list<array{section: string, label: string, before: string, after: string, changed: bool}> $rows */
    /** @var string $baselineLabel */
    /** @var string $candidateLabel */
    /** @var list<string> $moderationNotes */
    $moderationNotes ??= [];
@endphp

<div class="space-y-4">
    @if ($moderationNotes !== [])
        <div class="rounded-lg border border-amber-300 bg-amber-50 p-4 text-sm text-amber-950 dark:border-amber-700/60 dark:bg-amber-950/30 dark:text-amber-100">
            <p class="font-semibold">Moderation checks requiring attention before approval</p>
            <ul class="mt-2 list-disc space-y-1 pl-5">
                @foreach ($moderationNotes as $note)
                    <li>{{ $note }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="overflow-hidden rounded-xl border border-gray-200 dark:border-white/10">
        <table class="w-full divide-y divide-gray-200 text-left text-sm dark:divide-white/10">
            <thead class="bg-gray-50 text-xs font-semibold uppercase tracking-wide text-gray-600 dark:bg-white/5 dark:text-gray-300">
                <tr>
                    <th class="px-4 py-3">Section</th>
                    <th class="px-4 py-3">Field</th>
                    <th class="px-4 py-3">{{ $baselineLabel }}</th>
                    <th class="px-4 py-3">{{ $candidateLabel }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 bg-white dark:divide-white/5 dark:bg-transparent">
                @foreach ($rows as $row)
                    <tr @class([
                        'bg-amber-50/60 dark:bg-amber-500/10' => $row['changed'],
                    ])>
                        <td class="px-4 py-3 font-medium text-gray-500 dark:text-gray-400">{{ $row['section'] }}</td>
                        <td class="px-4 py-3 font-medium text-gray-900 dark:text-white">
                            {{ $row['label'] }}
                            @if ($row['changed'])
                                <span class="ml-1.5 inline-flex rounded bg-amber-100 px-1.5 py-0.5 text-[11px] font-semibold text-amber-800 dark:bg-amber-500/20 dark:text-amber-200">Changed</span>
                            @endif
                        </td>
                        <td class="whitespace-pre-line px-4 py-3 text-gray-600 dark:text-gray-300">{{ $row['before'] }}</td>
                        <td class="whitespace-pre-line px-4 py-3 text-gray-900 dark:text-white">{{ $row['after'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>

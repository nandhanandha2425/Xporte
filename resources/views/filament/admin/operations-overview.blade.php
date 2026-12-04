<x-filament-widgets::widget>
    <div class="grid grid-cols-1 gap-4 lg:grid-cols-2 xl:grid-cols-3">
        @foreach ($groups as $heading => $metrics)
            <x-filament::section :heading="$heading">
                <dl class="divide-y divide-gray-200 text-sm dark:divide-gray-700">
                    @foreach ($metrics as $label => $total)
                        <div class="flex items-start justify-between gap-4 py-2">
                            <dt>{{ $label }}</dt>
                            <dd class="font-semibold tabular-nums">{{ $total }}</dd>
                        </div>
                    @endforeach
                </dl>
            </x-filament::section>
        @endforeach
    </div>
    @if ($attention)
        <div class="mt-4 grid grid-cols-1 gap-4 lg:grid-cols-2 xl:grid-cols-3">
            @foreach ($attention as $heading => $items)
                <x-filament::section :heading="$heading">
                    <ul class="space-y-2 text-sm">
                        @foreach ($items as $item)
                            <li>{{ $item }}</li>
                        @endforeach
                    </ul>
                </x-filament::section>
            @endforeach
        </div>
    @endif
</x-filament-widgets::widget>

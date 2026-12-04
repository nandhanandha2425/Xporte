<div class="space-y-3 text-sm">
    @if ($scan->error)
        <p>{{ $scan->error }}</p>
    @elseif ($scan->findings)
        <ul class="space-y-3">
            @foreach ($scan->findings as $finding)
                <li class="rounded-lg border border-gray-300 p-3 dark:border-gray-700">
                    <p class="font-medium">{{ ucfirst(str_replace('_', ' ', $finding['kind'])) }}</p>
                    <p class="break-all">{{ $finding['match'] }}</p>
                    @if (isset($finding['page']))
                        <p>Page {{ $finding['page'] }}</p>
                    @elseif (isset($finding['part']))
                        <p>{{ $finding['part'] }}</p>
                    @endif
                </li>
            @endforeach
        </ul>
    @else
        <p>No findings have been recorded.</p>
    @endif
</div>

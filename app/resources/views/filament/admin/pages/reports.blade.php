<x-filament-panels::page>
    <div class="grid gap-6 lg:grid-cols-2">
        <x-filament::section>
            <x-slot name="heading">Quotation funnel</x-slot>
            <x-slot name="description">Unique quotations that have reached each stage to date</x-slot>
            <dl class="divide-y divide-gray-200 text-sm dark:divide-gray-800">
                @foreach ($report['funnel'] as $row)
                    <div class="flex justify-between gap-4 py-2">
                        <dt>{{ $row['stage'] }}</dt>
                        <dd class="font-semibold tabular-nums">{{ number_format($row['count']) }}</dd>
                    </div>
                @endforeach
            </dl>
        </x-filament::section>

        <div class="space-y-6">
            <x-filament::section>
                <x-slot name="heading">Offer conversion</x-slot>
                <x-slot name="description">Acceptance among quotations with an offer sent</x-slot>
                <dl class="grid gap-3 text-sm sm:grid-cols-3">
                    <div><dt>Quotations sent</dt><dd class="font-semibold tabular-nums">{{ number_format($report['conversion']['quoted']) }}</dd></div>
                    <div><dt>Accepted quotations</dt><dd class="font-semibold tabular-nums">{{ number_format($report['conversion']['accepted']) }}</dd></div>
                    <div><dt>Acceptance rate</dt><dd class="font-semibold tabular-nums">{{ $report['conversion']['rate'] }}</dd></div>
                </dl>
            </x-filament::section>

            @if ($report['margin'] !== null)
                <x-filament::section>
                    <x-slot name="heading">Accepted offer margin</x-slot>
                    <x-slot name="description">Offer subtotals before GST and rounding, in INR</x-slot>
                    <dl class="grid gap-3 text-sm sm:grid-cols-3">
                        <div><dt>Subtotal</dt><dd class="font-semibold tabular-nums">₹{{ $report['margin']['subtotal'] }}</dd></div>
                        <div><dt>Supplier cost</dt><dd class="font-semibold tabular-nums">₹{{ $report['margin']['cost'] }}</dd></div>
                        <div><dt>Margin</dt><dd class="font-semibold tabular-nums">₹{{ $report['margin']['amount'] }}</dd></div>
                    </dl>
                </x-filament::section>
            @endif
        </div>
    </div>

    <x-filament::section>
        <x-slot name="heading">Supplier responses</x-slot>
        <x-slot name="description">Response rate uses briefs that weren’t withdrawn. On-time rate uses submitted responses.</x-slot>
        <div class="overflow-x-auto">
            <table class="w-full table-auto text-sm">
                <caption class="sr-only">Supplier response history</caption>
                <thead>
                    <tr class="border-b border-gray-200 dark:border-gray-800">
                        <th scope="col" class="py-2 pe-4 text-start">Supplier</th>
                        <th scope="col" class="px-3 py-2 text-end">Briefs</th>
                        <th scope="col" class="px-3 py-2 text-end">Responses</th>
                        <th scope="col" class="px-3 py-2 text-end">On time</th>
                        <th scope="col" class="px-3 py-2 text-end">Response rate</th>
                        <th scope="col" class="py-2 ps-3 text-end">On-time rate</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200 dark:divide-gray-800">
                    @forelse ($report['suppliers'] as $row)
                        <tr>
                            <th scope="row" class="py-2 pe-4 text-start font-medium">{{ $row['name'] }}</th>
                            <td class="px-3 py-2 text-end tabular-nums">{{ number_format($row['assigned']) }}</td>
                            <td class="px-3 py-2 text-end tabular-nums">{{ number_format($row['responded']) }}</td>
                            <td class="px-3 py-2 text-end tabular-nums">{{ number_format($row['on_time']) }}</td>
                            <td class="px-3 py-2 text-end tabular-nums">{{ $row['response_rate'] }}</td>
                            <td class="py-2 ps-3 text-end tabular-nums">{{ $row['on_time_rate'] }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-2 text-gray-600 dark:text-gray-400">No supplier briefs yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-filament::section>

    <x-filament::section>
        <x-slot name="heading">Published products</x-slot>
        <x-slot name="description">Products from approved suppliers, counted once per category and sourcing type</x-slot>
        <div class="overflow-x-auto">
            <table class="w-full table-auto text-sm">
                <caption class="sr-only">Published products by category and sourcing type</caption>
                <thead>
                    <tr class="border-b border-gray-200 dark:border-gray-800">
                        <th scope="col" class="py-2 pe-4 text-start">Category</th>
                        <th scope="col" class="px-3 py-2 text-start">Sourcing type</th>
                        <th scope="col" class="py-2 ps-3 text-end">Products</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200 dark:divide-gray-800">
                    @forelse ($report['products'] as $row)
                        <tr>
                            <th scope="row" class="py-2 pe-4 text-start font-medium">{{ $row['category'] }}</th>
                            <td class="px-3 py-2">{{ $row['type'] }}</td>
                            <td class="py-2 ps-3 text-end tabular-nums">{{ number_format($row['count']) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="py-2 text-gray-600 dark:text-gray-400">No published products yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-filament::section>
</x-filament-panels::page>

<div class="space-y-3 text-sm">
    <dl class="grid grid-cols-2 gap-2">
        <div>
            <dt class="text-gray-600 dark:text-gray-400">Valid through</dt>
            <dd>{{ $response->valid_until->toFormattedDateString() }}</dd>
        </div>
        @if ($response->shipping_cost !== null)
            <div>
                <dt class="text-gray-600 dark:text-gray-400">Shipping cost</dt>
                <dd>{{ $currency }} {{ $response->shipping_cost }}</dd>
            </div>
        @endif
    </dl>
    <ul class="space-y-2">
        @foreach ($response->lines as $line)
            <li class="border-t border-gray-200 pt-2 dark:border-gray-700">
                <span class="font-medium">{{ $line->requestItem->product_name }}</span> · {{ $currency }} {{ $line->unit_price }} per {{ $line->requestItem->unit }}
                @if ($line->price_tiers !== [])
                    <ul class="list-disc pl-4">
                        @foreach ($line->price_tiers as $tier)
                            <li>{{ $tier['min_qty'] }}{{ $tier['max_qty'] === null ? '+' : '–'.$tier['max_qty'] }} · {{ $currency }} {{ $tier['unit_price'] }} per {{ $line->requestItem->unit }}</li>
                        @endforeach
                    </ul>
                @endif
            </li>
        @endforeach
    </ul>
</div>

@php
    $commercialDetails = array_filter([
        'Stock available' => $offering->availableQuantity === null ? null : \App\Support\Storefront\Formats::quantity($offering->availableQuantity, $product->unit),
        'Capacity remaining' => $offering->remainingCapacity === null ? null : \App\Support\Storefront\Formats::quantity($offering->remainingCapacity, $product->unit),
        'Monthly capacity' => $offering->monthlyCapacity === null ? null : \App\Support\Storefront\Formats::quantity($offering->monthlyCapacity, $product->unit),
        'Available from' => $offering->availableFrom,
        'Estimated delivery' => $offering->estimatedDeliveryDate,
        'Pack size' => $offering->packageQuantity === null ? null : \App\Support\Storefront\Formats::quantity($offering->packageQuantity, $product->unit),
        'Samples' => $offering->sampleAvailable ? ($showPrices && $offering->samplePrice !== null ? $money($offering->samplePrice) : 'Available') : null,
        'Custom order minimum' => $offering->customizationMoq === null ? null : \App\Support\Storefront\Formats::quantity($offering->customizationMoq, $product->unit),
    ], fn (?string $value): bool => $value !== null);
@endphp

@if ($commercialDetails !== [])
    <dl class="mt-4 grid grid-cols-2 gap-x-4 gap-y-2 border-b border-slate-100 pb-4 text-sm">
        @foreach ($commercialDetails as $label => $value)
            <div>
                <dt class="text-xs text-slate-600">{{ $label }}</dt>
                <dd class="mt-1 font-semibold text-slate-950">{{ $value }}</dd>
            </div>
        @endforeach
    </dl>
@endif

@if ($showPrices && $offering->priceTiers !== [])
    <table class="mt-4 w-full text-left text-sm">
        <caption class="pb-1 text-left text-sm font-bold text-slate-950">Volume pricing</caption>
        <thead class="border-b border-slate-200 text-xs text-slate-600">
            <tr>
                <th scope="col" class="py-2 font-medium">Quantity</th>
                <th scope="col" class="py-2 text-right font-medium">Indicative unit price</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
            @foreach ($offering->priceTiers as $tier)
                <tr>
                    <td class="py-2 text-slate-700">
                        {{ \App\Support\Storefront\Formats::number($tier['min_qty']) }}{{ $tier['max_qty'] !== null ? ' – '.\App\Support\Storefront\Formats::number($tier['max_qty']) : '+' }} {{ \App\Support\Storefront\Formats::unit($product->unit, $tier['max_qty'] ?? $tier['min_qty']) }}
                    </td>
                    <td class="py-2 text-right font-semibold text-slate-950">{{ $money($tier['unit_price']) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endif

@if ($offering->customizations !== [] || $offering->productionSpecs !== null)
    <div class="mt-4 space-y-3 border-t border-slate-100 pt-4 text-sm leading-relaxed text-slate-700">
        @if ($offering->productionSpecs !== null)
            <div>
                <h3 class="font-bold text-slate-950">Production details</h3>
                <p class="mt-1">{{ $offering->productionSpecs }}</p>
            </div>
        @endif
        @if ($offering->customizations !== [])
            <div>
                <h3 class="font-bold text-slate-950">Customization options</h3>
                <ul class="mt-1 list-disc space-y-1 pl-5">
                    @foreach ($offering->customizations as $customization)
                        <li>
                            {{ \Illuminate\Support\Str::headline($customization['kind']) }}
                            @if ($customization['description'] !== '')
                                · {{ $customization['description'] }}
                            @endif
                            @if ($showPrices && $customization['extra_charge'] !== null)
                                (+{{ $money($customization['extra_charge']) }})
                            @endif
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif
    </div>
@endif

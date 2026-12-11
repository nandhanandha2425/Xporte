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
    <dl class="mt-3 grid grid-cols-2 gap-3 text-sm sm:grid-cols-3">
        @foreach ($commercialDetails as $label => $value)
            <div class="rounded-2xl border border-slate-200 px-4 py-3">
                <dt class="text-xs text-slate-600">{{ $label }}</dt>
                <dd class="mt-1 font-semibold text-slate-950">{{ $value }}</dd>
            </div>
        @endforeach
    </dl>
@endif

@if ($showPrices && $offering->priceTiers !== [])
    <h3 class="mt-6 mb-3 text-sm font-bold text-slate-950">Volume pricing</h3>
    <div class="overflow-hidden rounded-2xl ring-1 ring-slate-200">
    <table aria-label="Volume pricing" class="w-full text-left text-sm">
        <thead class="bg-slate-50 text-xs text-slate-600">
            <tr>
                <th scope="col" class="px-4 py-2.5 font-medium">Quantity</th>
                <th scope="col" class="px-4 py-2.5 text-right font-medium">Indicative unit price</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
            @foreach ($offering->priceTiers as $tier)
                <tr @class(['bg-brand-50/60' => $loop->last])>
                    <td class="px-4 py-3 text-slate-700">
                        {{ \App\Support\Storefront\Formats::number($tier['min_qty']) }}{{ $tier['max_qty'] !== null ? ' – '.\App\Support\Storefront\Formats::number($tier['max_qty']) : '+' }} {{ \App\Support\Storefront\Formats::unit($product->unit, $tier['max_qty'] ?? $tier['min_qty']) }}
                    </td>
                    <td class="px-4 py-3 text-right font-bold text-slate-950">{{ $money($tier['unit_price']) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
    </div>
@endif

@if ($offering->customizations !== [] || $offering->productionSpecs !== null)
    <div class="mt-6 space-y-5 text-sm leading-relaxed text-slate-700">
        @if ($offering->productionSpecs !== null)
            <div>
                <h3 class="font-bold text-slate-950">Production details</h3>
                <p class="mt-1">{{ $offering->productionSpecs }}</p>
            </div>
        @endif
        @if ($offering->customizations !== [])
            <div>
                <h3 class="font-bold text-slate-950">Customization options</h3>
                <ul class="mt-2 space-y-2">
                    @foreach ($offering->customizations as $customization)
                        <li class="flex items-start gap-2 rounded-xl bg-slate-50 px-3 py-2.5">
                            @svg('heroicon-o-check-circle', 'mt-0.5 size-5 shrink-0 text-brand-700', ['aria-hidden' => 'true'])
                            <span>
                            {{ \Illuminate\Support\Str::headline($customization['kind']) }}
                            @if ($customization['description'] !== '')
                                · {{ $customization['description'] }}
                            @endif
                            @if ($showPrices && $customization['extra_charge'] !== null)
                                <span class="font-semibold text-slate-950">(+{{ $money($customization['extra_charge']) }})</span>
                            @endif
                            </span>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif
    </div>
@endif

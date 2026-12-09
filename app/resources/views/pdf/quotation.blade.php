<!doctype html>
<html lang="en-IN">
<head>
    <meta charset="utf-8">
    <title>{{ $offer->number }}</title>
    <style>
        @font-face { font-family: Noto; src: url("{{ $font }}") format("truetype"); }
        @page { margin: 34pt 36pt 45pt; }
        body { color: #192333; font: 9pt Noto, "DejaVu Sans", sans-serif; line-height: 1.45; }
        h1, h2, p { margin: 0 0 7pt; }
        h1 { font-size: 22pt; }
        h2 { font-size: 11pt; }
        table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        th, td { text-align: left; vertical-align: top; overflow-wrap: break-word; }
        .header { border-bottom: 2pt solid #fe5802; margin-bottom: 14pt; }
        .header td { padding-bottom: 10pt; }
        .brand { color: #041a39; font-size: 16pt; }
        .tag { color: #c2410c; font-size: 9pt; }
        .muted { color: #526173; }
        .right { text-align: right; }
        .addresses { margin-bottom: 14pt; }
        .addresses td { background: #fff7ed; padding: 10pt; }
        .items { margin-bottom: 14pt; }
        .items th { background: #041a39; color: #fff; }
        .items th, .items td { padding: 5pt; border-bottom: 1pt solid #fed7aa; }
        .summary { margin-bottom: 14pt; page-break-inside: avoid; }
        .summary td { padding: 3pt 0; }
        .grand td { border-top: 1pt solid #fe5802; padding: 6pt 0; font-size: 12pt; color: #041a39; }
        .terms { white-space: pre-line; overflow-wrap: break-word; }
        footer { position: fixed; bottom: -26pt; left: 0; right: 0; color: #526173; font-size: 8pt; }
        footer a { color: #c2410c; }
    </style>
</head>
<body>
@php
    $money = fn ($amount) => ($offer->currency === 'INR' ? '₹' : $offer->currency.' ').$amount;
@endphp
<table class="header">
    <tr>
        <td>
            @if (! empty($logoDataUri))
                <p style="margin-bottom: 4pt;"><img src="{{ $logoDataUri }}" alt="{{ $brand->site_name }}" style="height: 28pt; width: auto;"></p>
            @endif
            <p class="brand">{{ $brand->site_name }}</p>
            @if ($brand->legal_name && $brand->legal_name !== $brand->site_name)
                <p>{{ $brand->legal_name }}</p>
            @endif
            <p class="muted">{{ implode(', ', array_filter([$brand->address_line1, $brand->address_line2, $brand->city, $brand->pincode])) }}</p>
            @if ($offer->supplier_gstin)
                <p>GSTIN {{ $offer->supplier_gstin }}</p>
            @endif
        </td>
        <td class="right">
            <div class="tag">{{ $verificationUrl ? 'Commercial quotation' : 'Draft preview' }}</div>
            <h1>{{ $offer->number }}</h1>
            <p>Valid through {{ $offer->valid_until?->format('j F Y') }}</p>
        </td>
    </tr>
</table>
<table class="addresses">
    <tr>
        @foreach (['Bill to' => $offer->bill_to, 'Ship to' => $offer->ship_to] as $heading => $address)
            <td>
                <h2>{{ $heading }}</h2>
                @foreach (['name', 'company_name', 'address_line_1', 'address_line_2', 'city', 'state_code', 'postal_code', 'country_code', 'gstin'] as $key)
                    @if (filled($address[$key] ?? null))
                        <div>{{ $address[$key] }}</div>
                    @endif
                @endforeach
            </td>
        @endforeach
    </tr>
</table>
<table class="items">
    <thead>
        <tr>
            <th style="width: 35%">Description</th>
            <th style="width: 13%">HSN</th>
            <th style="width: 14%">Quantity</th>
            <th style="width: 8%">GST</th>
            <th style="width: 14%" class="right">Unit price</th>
            <th style="width: 16%" class="right">Amount</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($lines as $line)
            <tr>
                <td>{{ $line->description }}<br><span class="muted">{{ $line->offering_type?->getLabel() }}</span></td>
                <td>{{ $line->hsn_code }}</td>
                <td>{{ $line->quantity }} {{ $line->unit }}</td>
                <td>{{ $line->gst_rate }}%</td>
                <td class="right">{{ $money($line->customer_unit_price) }}</td>
                <td class="right">{{ $money($line->line_total) }}</td>
            </tr>
        @endforeach
        @foreach ($charges as $charge)
            <tr>
                <td>{{ $charge->description ?: $charge->kind->getLabel() }}</td>
                <td colspan="2"></td>
                <td>{{ $charge->gst_rate }}%</td>
                <td></td>
                <td class="right">{{ $money($charge->customer_amount) }}</td>
            </tr>
        @endforeach
    </tbody>
</table>
<table class="summary">
    <tr>
        <td rowspan="8" style="width: 58%">
            <h2>Amount in words</h2>
            <p>{{ $offer->amount_in_words }}</p>
            <p class="muted">{{ $offer->tax_treatment?->getLabel() }} · Prices {{ $offer->prices_include_gst ? 'include' : 'exclude' }} GST</p>
        </td>
        <td>Net subtotal</td><td class="right">{{ $money($offer->subtotal) }}</td>
    </tr>
    <tr><td>Taxable value</td><td class="right">{{ $money($offer->taxable_value) }}</td></tr>
    @foreach (['CGST' => $offer->cgst_amount, 'SGST' => $offer->sgst_amount, 'UTGST' => $offer->utgst_amount, 'IGST' => $offer->igst_amount, 'Round-off' => $offer->round_off] as $label => $amount)
        <tr><td>{{ $label }}</td><td class="right">{{ $money($amount) }}</td></tr>
    @endforeach
    <tr class="grand"><td><strong>Total</strong></td><td class="right"><strong>{{ $money($offer->grand_total) }}</strong></td></tr>
</table>
<h2>Commercial terms</h2>
@foreach (['Payment' => $offer->payment_terms, 'Delivery' => $offer->delivery_terms, 'Lead time' => $offer->lead_time_text, 'Warranty' => $offer->warranty_terms, 'Packaging' => $offer->packaging_terms, 'Additional terms' => $offer->other_terms, 'Notes' => $offer->customer_notes, 'Standard terms' => $offer->standard_terms_snapshot] as $heading => $term)
    @if (filled($term))
        <p class="terms"><strong>{{ $heading }}</strong><br>{{ $term }}</p>
    @endif
@endforeach
<footer>
    Valid through {{ $offer->valid_until?->format('j F Y') }}
    @if ($verificationUrl)
        · <a href="{{ $verificationUrl }}">Verify this quotation</a>
    @endif
</footer>
</body>
</html>

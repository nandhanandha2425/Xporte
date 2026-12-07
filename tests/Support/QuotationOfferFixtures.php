<?php

use App\Enums\QuotationStatus;
use App\Enums\TaxTreatment;
use App\Enums\VendorRequestStatus;
use App\Models\Quotation;
use App\Models\QuotationResponseLine;
use App\Models\QuotationVendorRequest;
use App\Models\Vendor;

/** @return array{Quotation, QuotationResponseLine} */
function quotationOfferSource(): array
{
    $vendor = Vendor::factory()->create();
    $quote = Quotation::factory()->create(['status' => QuotationStatus::VendorResponded]);
    $item = $quote->items()->create([
        'customer_id' => $quote->customer_id, 'product_name' => 'Canvas totes', 'quantity' => 10, 'unit' => 'piece',
    ]);
    $request = (new QuotationVendorRequest)->forceFill([
        'quotation_id' => $quote->id, 'vendor_id' => $vendor->id, 'quotation_code' => $quote->code,
        'status' => VendorRequestStatus::Responded, 'brief' => 'Canvas totes',
        'respond_by' => now()->addDay(), 'assigned_at' => now(), 'responded_at' => now(),
    ]);
    $request->save();
    $brief = $request->items()->create([
        'vendor_id' => $vendor->id, 'quotation_item_id' => $item->id,
        'product_name' => 'Canvas totes', 'quantity' => 10, 'unit' => 'piece',
    ]);
    $response = $request->responses()->make(['vendor_id' => $vendor->id, 'valid_until' => today()->addDays(10)]);
    $response->forceFill(['submitted_at' => now()])->save();
    $line = $response->lines()->create([
        'vendor_id' => $vendor->id, 'request_item_id' => $brief->id, 'unit_price' => '22.00',
        'price_tiers' => [['min_qty' => 10, 'max_qty' => null, 'unit_price' => '20.00']],
    ]);

    return [$quote->refresh(), $line];
}

/** @return array<string, mixed> */
function quotationOfferHeader(): array
{
    return [
        'supplier_gstin' => '33ABCDE1234F1Z5',
        'bill_to' => ['name' => 'Buyer', 'state_code' => '33', 'country_code' => 'IN'],
        'ship_to' => ['name' => 'Buyer', 'state_code' => '27', 'country_code' => 'IN'],
        'tax_treatment' => TaxTreatment::IntraState->value,
        'valid_until' => today()->addDays(5)->toDateString(),
    ];
}

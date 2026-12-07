<?php

namespace App\Domain\Quotations;

use App\Auth\Permissions;
use App\Domain\Pricing\AmountInWords;
use App\Domain\Pricing\GstCalculator;
use App\Domain\Pricing\MarkupResolver;
use App\Domain\Pricing\PlaceOfSupplyResolver;
use App\Domain\Pricing\PriceCalculator;
use App\Enums\ChargeKind;
use App\Enums\OfferStatus;
use App\Enums\QuotationStatus;
use App\Enums\TaxTreatment;
use App\Enums\VendorRequestStatus;
use App\Models\Quotation;
use App\Models\QuotationOffer;
use App\Models\QuotationResponseLine;
use App\Models\User;
use App\Rules\NoContactInfo;
use App\Settings\QuotationSettings;
use App\Settings\TaxSettings;
use App\Support\Database\DatabaseContext;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class OfferBuilder
{
    private const string Money = '/^\d{1,12}(?:\.\d{1,2})?$/D';

    private const array Terms = ['lead_time_text', 'payment_terms', 'delivery_terms', 'warranty_terms', 'packaging_terms', 'other_terms', 'customer_notes'];

    public function __construct(
        private readonly DatabaseContext $context,
        private readonly QuotationWorkflow $workflow,
        private readonly OfferingEligibility $eligibility,
        private readonly MarkupResolver $markups,
        private readonly PriceCalculator $prices,
        private readonly TaxSettings $taxSettings,
        private readonly QuotationSettings $quotationSettings,
        private readonly PlaceOfSupplyResolver $placeOfSupply,
        private readonly GstCalculator $gst,
        private readonly AmountInWords $words,
    ) {}

    /**
     * @param  array<string, mixed>  $header
     * @param  list<array<string, mixed>>  $lines
     * @param  list<array<string, mixed>>  $charges
     */
    public function saveDraft(User $staff, Quotation $quotation, array $header, array $lines, array $charges = [], ?QuotationOffer $draft = null): QuotationOffer
    {
        Gate::forUser($staff)->authorize('buildOffer', $quotation);
        $input = $this->validate($header, $lines, $charges);

        return $this->context->asSystem(fn () => DB::transaction(function () use ($staff, $quotation, $input, $draft): QuotationOffer {
            $locked = Quotation::query()->whereKey($quotation->id)->lockForUpdate()->firstOrFail();
            $staff = User::query()->findOrFail($staff->id);
            Gate::forUser($staff)->authorize('buildOffer', $locked);
            if ($locked->lock_version !== $quotation->lock_version) {
                throw new ConflictHttpException('The quotation changed. Refresh it before editing the offer.');
            }
            if ($locked->code === null || ! $this->workflow->allows($locked->status, QuotationStatus::QuoteSent)) {
                throw ValidationException::withMessages(['offer' => 'This quotation is not ready for a customer offer.']);
            }

            $offer = $this->draft($locked, $draft, $staff);
            [$header, $lines, $charges, $amounts] = $this->calculate($staff, $locked, $input);

            $offer->forceFill([...$header, ...$amounts])->save();
            $offer->lines()->delete();
            $offer->charges()->delete();
            $offer->lines()->createMany($lines);
            $offer->charges()->createMany($charges);
            $this->eligibility->forSending($offer);

            $overrides = collect($lines)->filter(fn (array $line): bool => $line['price_overridden'] || $line['moq_override_reason'] !== null)
                ->map(fn (array $line): array => array_intersect_key($line, array_flip(['response_line_id', 'override_reason', 'moq_override_reason'])))
                ->values()->all();
            activity('quotation')->performedOn($offer)->causedBy($staff)->event('offer_draft_saved')
                ->withProperties(['tax_override_reason' => $header['tax_override_reason'], 'line_overrides' => $overrides])
                ->log('Saved quotation offer draft');

            return $offer->refresh();
        }));
    }

    /**
     * @param  array<string, mixed>  $header
     * @param  list<array<string, mixed>>  $lines
     * @param  list<array<string, mixed>>  $charges
     * @return array{header: array<string, mixed>, lines: list<array<string, mixed>>, charges: list<array<string, mixed>>, totals: array<string, string>}
     */
    public function preview(User $staff, Quotation $quotation, array $header, array $lines, array $charges = []): array
    {
        Gate::forUser($staff)->authorize('buildOffer', $quotation);
        $input = $this->validate($header, $lines, $charges);
        [$header, $lines, $charges, $totals] = $this->context->asSystem(fn (): array => $this->calculate($staff, $quotation, $input));

        if (! Gate::forUser($staff)->allows(Permissions::PRICING_VIEW_MARGIN)) {
            unset($totals['margin_amount'], $totals['total_vendor_cost']);
            $lines = array_map(fn (array $line): array => array_diff_key($line, array_flip(['vendor_unit_cost', 'markup_percent', 'markup_fixed'])), $lines);
            $charges = array_map(fn (array $charge): array => array_diff_key($charge, ['vendor_cost' => true]), $charges);
        }

        return compact('header', 'lines', 'charges', 'totals');
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{array<string, mixed>, list<array<string, mixed>>, list<array<string, mixed>>, array<string, string>}
     */
    private function calculate(User $staff, Quotation $quotation, array $input): array
    {
        $header = $this->header($quotation, $staff, $input['header']);
        $lines = $this->lines($quotation, $staff, $input['lines'], $header['valid_until']);
        $charges = $this->charges($input['charges'] ?? [], $lines[0]['gst_rate'], $quotation->customer_id);

        return [$header, $lines, $charges, $this->totals($header['tax_treatment'], $lines, $charges, $header['prices_include_gst'])];
    }

    private function draft(Quotation $quotation, ?QuotationOffer $expected, User $staff): QuotationOffer
    {
        $latest = $quotation->offers()->orderByDesc('revision')->lockForUpdate()->first();
        if ($latest?->status === OfferStatus::Draft) {
            if ($latest->id !== $expected?->id || $latest->lock_version !== $expected->lock_version || $latest->pdf_media_id !== null) {
                throw new ConflictHttpException('The draft offer changed. Reload the quotation to continue.');
            }

            if ($latest->tax_overridden) {
                Gate::forUser($staff)->authorize('overrideTax', $quotation);
            }
            if ($latest->lines()->where(fn ($query) => $query->where('price_overridden', true)->orWhereNotNull('moq_override_reason'))->exists()) {
                Gate::forUser($staff)->authorize('overrideRules', $quotation);
            }

            return $latest->forceFill(['lock_version' => $latest->lock_version + 1]);
        }

        if ($expected !== null) {
            throw new ConflictHttpException('The selected draft is no longer available for editing.');
        }

        $revision = ($latest->revision ?? 0) + 1;

        return (new QuotationOffer)->forceFill([
            'quotation_id' => $quotation->id,
            'customer_id' => $quotation->customer_id,
            'revision' => $revision,
            'number' => $quotation->code.'-R'.$revision,
            'created_by' => $staff->id,
        ]);
    }

    /**
     * @param  array<string, mixed>  $header
     * @return array<string, mixed>
     */
    private function header(Quotation $quotation, User $staff, array $header): array
    {
        $gstin = strtoupper($header['supplier_gstin'] ?? '');
        $billTo = $header['bill_to'] ?? [];
        $shipTo = $header['ship_to'] ?? [];
        $treatment = TaxTreatment::from($header['tax_treatment']);
        $supplyCase = TaxTreatment::tryFrom($header['supply_case'] ?? '');
        $suggested = $this->placeOfSupply->suggest($gstin, $billTo, $shipTo, $supplyCase);
        $isExport = in_array($treatment, [TaxTreatment::ExportUnderLut, TaxTreatment::ExportWithIgst], true);
        $state = $header['place_of_supply_state_code'] ?? ($isExport ? null : $suggested['state_code']);
        if ($isExport && $state !== null) {
            throw ValidationException::withMessages(['header.place_of_supply_state_code' => 'An export uses a foreign place of supply.']);
        }
        if (! $isExport && $treatment !== TaxTreatment::Exempt && $state === null) {
            throw ValidationException::withMessages(['header.place_of_supply_state_code' => 'Select the place-of-supply state for this treatment.']);
        }
        if ($gstin === '' && $treatment !== TaxTreatment::Exempt) {
            throw ValidationException::withMessages(['header.supplier_gstin' => 'Select the marketplace GST registration for this offer.']);
        }

        $overridden = $supplyCase !== null || $suggested['treatment'] !== $treatment || $suggested['state_code'] !== $state;
        $overrideReason = $overridden ? $this->reason($header, 'tax_override_reason') : null;
        if ($overridden) {
            Gate::forUser($staff)->authorize('overrideTax', $quotation);
            if ($overrideReason === null) {
                throw ValidationException::withMessages(['header.tax_override_reason' => 'Record the facts supporting the special supply case or the reason for changing the suggestion.']);
            }
        }

        return [
            ...array_replace(array_fill_keys(self::Terms, null), array_intersect_key($header, array_flip(self::Terms))),
            'supplier_gstin' => $gstin !== '' ? $gstin : null,
            'bill_to' => $billTo,
            'ship_to' => $shipTo,
            'tax_treatment' => $treatment,
            'place_of_supply_state_code' => $state,
            'tax_basis' => $suggested['basis'],
            'tax_overridden' => $overridden,
            'tax_override_reason' => $overrideReason,
            'prices_include_gst' => $this->taxSettings->prices_include_gst,
            'valid_until' => $header['valid_until'] ?? today()->addDays($this->quotationSettings->offer_validity_days)->toDateString(),
            'standard_terms_snapshot' => $this->quotationSettings->standard_terms,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $inputs
     * @return list<array<string, mixed>>
     */
    private function lines(Quotation $quotation, User $staff, array $inputs, string $validUntil): array
    {
        $sources = QuotationResponseLine::query()
            ->whereIn('id', array_column($inputs, 'response_line_id'))
            ->whereHas('response.request', fn ($query) => $query->where('quotation_id', $quotation->id))
            ->with(['response.request', 'requestItem'])
            ->get()->keyBy('id');
        $items = $quotation->items()->with(['category', 'productRevision'])->get()->keyBy('id');
        $lines = [];

        foreach ($inputs as $index => $input) {
            $source = $sources->get((int) $input['response_line_id']);
            $response = $source?->response;
            $request = $response?->request;
            $brief = $source?->requestItem;
            $item = $items->get($brief->quotation_item_id ?? 0);
            $field = "lines.$index";
            if ($source === null || $item === null || $request?->status !== VendorRequestStatus::Responded || $brief?->request_id !== $request->id
                || $request->vendor_id !== $source->vendor_id || ! $response->is_current
                || $response->valid_until->toDateString() < $validUntil) {
                throw ValidationException::withMessages(["$field.response_line_id" => 'Select a current response valid through the date of this offer.']);
            }

            $quantity = (int) ($input['quantity'] ?? $brief->quantity);
            $vendorPrice = $this->vendorPrice($source, $quantity);
            $rule = $this->markups->resolve($brief->offering_type, $brief->product_id, $source->vendor_id, $item->category_id);
            $percent = $rule->percent ?? '0.0000';
            $fixed = $rule->fixed_amount ?? '0.00';
            $suggested = $this->prices->unitPrice($vendorPrice, $percent, $fixed);
            if ($suggested === null) {
                throw ValidationException::withMessages(["$field.response_line_id" => 'Select a supplier response with a price for this quantity.']);
            }

            $price = BigDecimal::of((string) ($input['customer_unit_price'] ?? $suggested))->toScale(2);
            $priceOverridden = ! $price->isEqualTo($suggested);
            $reason = $priceOverridden ? $this->reason($input, 'override_reason') : null;
            $moqReason = $this->reason($input, 'moq_override_reason');
            if ($priceOverridden || $moqReason !== null) {
                Gate::forUser($staff)->authorize('overrideRules', $quotation);
            }
            if ($priceOverridden && $reason === null) {
                throw ValidationException::withMessages(["$field.override_reason" => 'Explain the change to the suggested customer price.']);
            }
            if ($price->isNegative()) {
                throw ValidationException::withMessages(["$field.customer_unit_price" => 'Enter a non-negative customer price.']);
            }

            $lines[] = [
                'customer_id' => $quotation->customer_id,
                'quotation_item_id' => $item->id,
                'response_line_id' => $source->id,
                'supplier_vendor_id' => $source->vendor_id,
                'description' => $input['description'] ?? $brief->product_name,
                'offering_type' => $brief->offering_type,
                'hsn_code' => $input['hsn_code'] ?? $item->productRevision->hsn_code ?? $item->category->default_hsn_code ?? null,
                'quantity' => $quantity,
                'unit' => $brief->unit,
                'vendor_unit_cost' => $vendorPrice,
                'markup_percent' => $percent,
                'markup_fixed' => $fixed,
                'customer_unit_price' => $this->storable($price),
                'price_overridden' => $priceOverridden,
                'override_reason' => $reason,
                'moq_override_reason' => $moqReason,
                'gst_rate' => (string) ($input['gst_rate'] ?? $item->category->default_gst_rate ?? $this->taxSettings->default_gst_rate),
                'line_total' => $this->storable($price->multipliedBy($quantity)),
                'sort_order' => $index,
            ];
        }

        return $lines;
    }

    private function vendorPrice(QuotationResponseLine $source, int $quantity): string
    {
        foreach ($source->price_tiers ?? [] as $tier) {
            if ($quantity >= $tier['min_qty'] && ($tier['max_qty'] === null || $quantity <= $tier['max_qty'])) {
                return (string) $tier['unit_price'];
            }
        }

        return $source->unit_price;
    }

    /**
     * @param  list<array<string, mixed>>  $inputs
     * @return list<array<string, mixed>>
     */
    private function charges(array $inputs, string $defaultRate, ?int $customerId): array
    {
        return array_map(fn (array $charge, int $index): array => [
            'kind' => $charge['kind'],
            'customer_id' => $customerId,
            'description' => $charge['description'] ?? null,
            'vendor_cost' => $charge['vendor_cost'] ?? null,
            'customer_amount' => (string) $charge['customer_amount'],
            'gst_rate' => (string) ($charge['gst_rate'] ?? $defaultRate),
            'sort_order' => $index,
        ], $inputs, array_keys($inputs));
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @param  list<array<string, mixed>>  $charges
     * @return array<string, string>
     */
    private function totals(TaxTreatment $treatment, array $lines, array $charges, bool $pricesIncludeGst): array
    {
        $vendorCost = BigDecimal::zero();
        foreach ($lines as $line) {
            $vendorCost = $vendorCost->plus(BigDecimal::of($line['vendor_unit_cost'])->multipliedBy($line['quantity']));
        }
        foreach ($charges as $charge) {
            $vendorCost = $vendorCost->plus($charge['vendor_cost'] ?? '0');
        }

        $totals = $this->gst->calculate(
            $treatment,
            array_map(fn (array $line): array => ['amount' => $line['line_total'], 'gst_rate' => $line['gst_rate']], $lines),
            array_map(fn (array $charge): array => ['amount' => $charge['customer_amount'], 'gst_rate' => $charge['gst_rate']], $charges),
            $pricesIncludeGst,
        );
        foreach ($totals as $total) {
            $this->storable(BigDecimal::of($total));
        }

        return [
            ...$totals,
            'amount_in_words' => $this->words->format($totals['grand_total']),
            'total_vendor_cost' => $this->storable($vendorCost),
            'margin_amount' => $this->storable(BigDecimal::of($totals['subtotal'])->minus($vendorCost)),
        ];
    }

    private function storable(BigDecimal $value): string
    {
        if ($value->abs()->isGreaterThan('999999999999.99')) {
            throw ValidationException::withMessages(['offer' => 'The quotation amount exceeds the supported limit.']);
        }

        return (string) $value->toScale(2);
    }

    /** @param array<string, mixed> $fields */
    private function reason(array $fields, string $key): ?string
    {
        $reason = trim((string) ($fields[$key] ?? ''));

        return $reason === '' ? null : $reason;
    }

    /**
     * @param  array<string, mixed>  $header
     * @param  list<array<string, mixed>>  $lines
     * @param  list<array<string, mixed>>  $charges
     * @return array<string, mixed>
     */
    private function validate(array $header, array $lines, array $charges): array
    {
        $state = Rule::in(array_map(strval(...), array_keys($this->taxSettings->states)));
        $money = ['regex:'.self::Money];
        $rate = ['regex:'.self::Money, 'numeric', 'between:0,100'];
        $address = 'array:name,company_name,address_line_1,address_line_2,city,state_code,postal_code,country_code,gstin';
        $rules = [
            'header.supplier_gstin' => ['nullable', 'string', 'size:15'],
            'header.bill_to' => ['nullable', $address],
            'header.ship_to' => ['nullable', $address],
            'header.tax_treatment' => ['required', 'string', Rule::enum(TaxTreatment::class)],
            'header.supply_case' => ['nullable', 'string', Rule::enum(TaxTreatment::class)],
            'header.place_of_supply_state_code' => ['nullable', 'string', $state],
            'header.tax_override_reason' => ['nullable', 'string', 'max:500'],
            'header.valid_until' => ['nullable', 'date_format:Y-m-d', 'after:today'],
            'lines' => ['required', 'array', 'list', 'max:100'],
            'lines.*.response_line_id' => ['required', 'integer', 'min:1', 'distinct'],
            'lines.*.quantity' => ['nullable', 'integer', 'between:1,2147483647'],
            'lines.*.description' => ['nullable', 'string', 'max:500', new NoContactInfo],
            'lines.*.hsn_code' => ['nullable', 'string', 'regex:/^\d{4,8}$/D'],
            'lines.*.gst_rate' => ['nullable', ...$rate],
            'lines.*.customer_unit_price' => ['nullable', ...$money],
            'lines.*.override_reason' => ['nullable', 'string', 'max:500'],
            'lines.*.moq_override_reason' => ['nullable', 'string', 'max:500'],
            'charges' => ['array', 'list', 'max:25'],
            'charges.*.kind' => ['required', 'string', Rule::enum(ChargeKind::class)],
            'charges.*.description' => ['nullable', 'string', 'max:200', new NoContactInfo],
            'charges.*.vendor_cost' => ['nullable', ...$money],
            'charges.*.customer_amount' => ['required', ...$money],
            'charges.*.gst_rate' => ['nullable', ...$rate],
        ];
        foreach (self::Terms as $term) {
            $rules["header.$term"] = ['nullable', 'string', $term === 'lead_time_text' ? 'max:200' : 'max:4000', new NoContactInfo];
        }
        foreach (['bill_to', 'ship_to'] as $key) {
            foreach (['name', 'company_name', 'address_line_1', 'address_line_2', 'city', 'postal_code'] as $field) {
                $rules["header.$key.$field"] = ['nullable', 'string', 'max:200'];
            }
            $rules["header.$key.state_code"] = ['nullable', 'string', $state];
            $rules["header.$key.country_code"] = ['nullable', 'string', 'regex:/^[A-Za-z]{2}$/D'];
            $rules["header.$key.gstin"] = ['nullable', 'string', 'size:15'];
        }

        return Validator::make(compact('header', 'lines', 'charges'), $rules)->validate();
    }
}

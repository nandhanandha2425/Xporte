<?php

namespace App\Filament\Admin\Resources\QuotationResource\Actions;

use App\Auth\Permissions;
use App\Domain\Pricing\PlaceOfSupplyResolver;
use App\Domain\Quotations\OfferBuilder;
use App\Domain\Quotations\QuotationWorkflow;
use App\Enums\ChargeKind;
use App\Enums\OfferStatus;
use App\Enums\QuotationStatus;
use App\Enums\TaxTreatment;
use App\Enums\VendorRequestStatus;
use App\Enums\VendorStatus;
use App\Models\Quotation;
use App\Models\QuotationOffer;
use App\Models\QuotationOfferCharge;
use App\Models\QuotationOfferLine;
use App\Models\QuotationResponseLine;
use App\Models\User;
use App\Settings\QuotationSettings;
use App\Settings\TaxSettings;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Enums\Width;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class OfferEditorAction
{
    private const array Terms = [
        'lead_time_text' => 'Lead time',
        'payment_terms' => 'Payment',
        'delivery_terms' => 'Delivery',
        'warranty_terms' => 'Warranty',
        'packaging_terms' => 'Packaging',
        'other_terms' => 'Other terms',
        'customer_notes' => 'Notes for the buyer',
    ];

    private const array SpecialCases = [
        TaxTreatment::ExportWithIgst,
        TaxTreatment::ExportUnderLut,
        TaxTreatment::SezWithIgst,
        TaxTreatment::SezUnderLut,
        TaxTreatment::Exempt,
    ];

    public static function make(Quotation $quotation): Action
    {
        return Action::make('editOffer')
            ->label(fn (): string => self::draft($quotation) === null ? 'Build offer' : 'Edit offer draft')
            ->modalHeading('Customer offer')
            ->modalSubmitActionLabel('Save draft')
            ->modalWidth(Width::SevenExtraLarge)
            ->authorize(fn (): bool => Gate::allows('buildOffer', $quotation) && Gate::allows('viewContact', $quotation))
            ->visible(function () use ($quotation): bool {
                if (! app(QuotationWorkflow::class)->allows($quotation->status, QuotationStatus::QuoteSent)) {
                    return false;
                }
                $draft = self::draft($quotation);

                return $draft === null
                    ? self::sources($quotation)->exists()
                    : $draft->pdf_media_id === null
                        && (! $draft->tax_overridden || Gate::allows('overrideTax', $quotation))
                        && (Gate::allows('overrideRules', $quotation) || ! $draft->lines()->where(fn ($query) => $query
                            ->where('price_overridden', true)->orWhereNotNull('moq_override_reason'))->exists());
            })
            ->fillForm(fn (): array => self::fill($quotation))
            ->schema(fn (): array => self::fields($quotation))
            ->action(function (array $data, Action $action, OfferBuilder $builder) use ($quotation): void {
                $actor = self::actor();
                try {
                    $draft = self::draft($quotation);
                    if ((int) $data['quotation_version'] !== $quotation->lock_version
                        || (int) ($data['draft_id'] ?? 0) !== ($draft->id ?? 0)
                        || (int) ($data['draft_version'] ?? 0) !== ($draft->lock_version ?? 0)) {
                        throw new ConflictHttpException('The quotation or draft changed. Reopen the editor and review the updated details.');
                    }

                    $builder->saveDraft(
                        $actor,
                        $quotation,
                        self::normalizeHeader((array) $data['header']),
                        array_values((array) ($data['lines'] ?? [])),
                        self::normalizeCharges((array) ($data['charges'] ?? [])),
                        $draft,
                    );
                } catch (ConflictHttpException|ValidationException $exception) {
                    Notification::make()->danger()->title('Offer draft could not be saved')->body($exception->getMessage())->send();
                    $action->halt();
                }

                $quotation->refresh();
                Notification::make()->success()->title('Offer draft saved')->send();
            });
    }

    private static function draft(Quotation $quotation): ?QuotationOffer
    {
        return $quotation->offers()->where('status', OfferStatus::Draft)->orderByDesc('revision')->first();
    }

    /** @return array<string, mixed> */
    private static function fill(Quotation $quotation): array
    {
        Gate::authorize('viewContact', $quotation);
        activity('privacy')->causedBy(self::actor())->performedOn($quotation)->event('contact_revealed')
            ->log('Viewed buyer billing and delivery details in the offer editor');
        $draft = self::draft($quotation);
        $maySeeCosts = Gate::allows(Permissions::PRICING_VIEW_MARGIN);
        $registrations = app(TaxSettings::class)->registrations;
        $treatment = $draft?->tax_treatment;
        $header = [
            'supplier_gstin' => $draft->supplier_gstin ?? (count($registrations) === 1 ? $registrations[0]['gstin'] : null),
            'bill_to' => $draft->bill_to ?? [
                'name' => $quotation->contact_name,
                'company_name' => $quotation->contact_company,
                'gstin' => $quotation->contact_gstin,
                'state_code' => $quotation->contact_gstin === null ? null : substr($quotation->contact_gstin, 0, 2),
                'country_code' => 'IN',
            ],
            'ship_to' => $draft->ship_to ?? [
                'name' => $quotation->contact_name,
                'city' => $quotation->delivery_city,
                'state_code' => $quotation->delivery_state_code,
                'postal_code' => $quotation->delivery_pincode,
                'country_code' => $quotation->delivery_country_code,
            ],
            'tax_treatment' => $treatment?->value,
            'supply_case' => in_array($treatment, self::SpecialCases, true) ? $treatment->value : null,
            'place_of_supply_state_code' => $draft->place_of_supply_state_code ?? null,
            'tax_override_reason' => $draft->tax_override_reason ?? null,
            'valid_until' => $draft?->valid_until?->toDateString() ?? today()->addDays(app(QuotationSettings::class)->offer_validity_days)->toDateString(),
        ];
        foreach (self::Terms as $field => $label) {
            $header[$field] = $draft?->getAttribute($field);
        }

        return [
            'quotation_version' => $quotation->lock_version,
            'draft_id' => $draft->id ?? null,
            'draft_version' => $draft->lock_version ?? null,
            'header' => $header,
            'lines' => $draft?->lines()->orderBy('sort_order')->get()->map(fn (QuotationOfferLine $line): array => [
                'response_line_id' => $line->response_line_id,
                'quantity' => $line->quantity,
                'description' => $line->description,
                'hsn_code' => $line->hsn_code,
                'gst_rate' => $line->gst_rate,
                'customer_unit_price' => $line->price_overridden ? $line->customer_unit_price : null,
                'override_reason' => $line->override_reason,
                'moq_override_reason' => $line->moq_override_reason,
            ])->all() ?? [[]],
            'charges' => $draft?->charges()->orderBy('sort_order')->get()->map(fn (QuotationOfferCharge $charge): array => [
                'kind' => $charge->kind->value,
                'description' => $charge->description,
                'customer_amount' => $charge->customer_amount,
                'gst_rate' => $charge->gst_rate,
                ...($maySeeCosts ? ['vendor_cost' => $charge->vendor_cost] : []),
            ])->all() ?? [],
        ];
    }

    /** @return array<int, mixed> */
    private static function fields(Quotation $quotation): array
    {
        $settings = app(TaxSettings::class);
        $states = collect($settings->states)->mapWithKeys(fn (array $state, int|string $code): array => [$code => $state['name']])->all();
        $registrations = collect($settings->registrations)->mapWithKeys(
            fn (array $registration): array => [$registration['gstin'] => $registration['label'].' · '.$registration['gstin']],
        )->all();
        $mayOverride = Gate::allows('overrideRules', $quotation);
        $mayOverrideTax = Gate::allows('overrideTax', $quotation);
        $maySeeCosts = Gate::allows(Permissions::PRICING_VIEW_MARGIN);

        return [
            Hidden::make('quotation_version'),
            Hidden::make('draft_id'),
            Hidden::make('draft_version'),
            Section::make('Billing and tax')->statePath('header')->columns()->schema([
                self::address('bill_to', 'Bill to', $states, withGstin: true),
                self::address('ship_to', 'Ship to', $states),
                Select::make('supplier_gstin')->label('Marketplace GST registration')->options($registrations)->native(false)->live(),
                DatePicker::make('valid_until')->label('Offer valid through')->minDate(today()->addDay())->required()->live(),
                Select::make('supply_case')->label('Documented supply case')->options(
                    collect(self::SpecialCases)->mapWithKeys(fn (TaxTreatment $case): array => [$case->value => $case->getLabel()])->all(),
                )->visible($mayOverrideTax)->live(),
                Placeholder::make('tax_suggestion')->label('Suggested treatment')->content(fn (Get $get): string => self::suggestion($get)),
                Select::make('tax_treatment')->label('Confirm tax treatment')->options(TaxTreatment::class)->native(false)->required()->live(),
                Select::make('place_of_supply_state_code')->label('Place of supply override')->options($states)->searchable()->visible($mayOverrideTax)->live(),
                Textarea::make('tax_override_reason')->label('Evidence or reason for tax change')->rows(2)->maxLength(500)
                    ->visible($mayOverrideTax)->columnSpanFull()->live(onBlur: true),
            ]),
            Repeater::make('lines')->label('Priced lines')->minItems(1)->maxItems(100)->columnSpanFull()->columns(3)
                ->addActionLabel('Add priced line')->schema([
                    Select::make('response_line_id')->label('Supplier response')->required()->searchable()->live()->columnSpanFull()
                        ->getSearchResultsUsing(fn (string $search): array => self::sourceOptions($quotation, $search))
                        ->getOptionLabelUsing(fn (mixed $value): ?string => self::sourceOption($quotation, $value)),
                    TextInput::make('quantity')->integer()->minValue(1)->maxValue(2147483647)->live(onBlur: true)
                        ->placeholder('Requested quantity'),
                    TextInput::make('hsn_code')->label('HSN code')->maxLength(8)->live(onBlur: true),
                    TextInput::make('gst_rate')->label('GST rate')->suffix('%')->numeric()->minValue(0)->maxValue(100)->live(onBlur: true)
                        ->placeholder('Category default'),
                    TextInput::make('description')->maxLength(500)->columnSpanFull()->live(onBlur: true)
                        ->placeholder('Description from the sourcing brief'),
                    ...($mayOverride ? [
                        self::amount('customer_unit_price', 'Unit price override'),
                        TextInput::make('override_reason')->label('Reason for price change')->maxLength(500)->columnSpan(2)->live(onBlur: true),
                        TextInput::make('moq_override_reason')->label('Reason for pricing below the minimum quantity')->maxLength(500)
                            ->columnSpanFull()->live(onBlur: true),
                    ] : []),
                ]),
            Repeater::make('charges')->label('Additional charges')->maxItems(25)->columnSpanFull()->columns(3)
                ->addActionLabel('Add charge')->schema([
                    Select::make('kind')->options(ChargeKind::class)->native(false)->required()->live(),
                    self::amount('customer_amount', 'Charge to buyer')->required(),
                    TextInput::make('gst_rate')->label('GST rate')->suffix('%')->numeric()->minValue(0)->maxValue(100)->live(onBlur: true)
                        ->placeholder('First priced line'),
                    TextInput::make('description')->maxLength(200)->live(onBlur: true)->columnSpan($maySeeCosts ? 2 : 'full'),
                    ...($maySeeCosts ? [self::amount('vendor_cost', 'Supplier cost')] : []),
                ]),
            Placeholder::make('totals')->label('Offer totals')->content(fn (Get $get): string => self::totals($quotation, $get))
                ->extraAttributes(['class' => 'whitespace-pre-wrap tabular-nums'])->columnSpanFull(),
            Section::make('Commercial terms')->statePath('header')->columns()->schema(
                collect(self::Terms)->map(fn (string $label, string $field) => $field === 'lead_time_text'
                    ? TextInput::make($field)->label($label)->maxLength(200)
                    : Textarea::make($field)->label($label)->rows(2)->maxLength(4000))->values()->all(),
            )->collapsed(),
        ];
    }

    /** @param array<int|string, string> $states */
    private static function address(string $prefix, string $label, array $states, bool $withGstin = false): Section
    {
        return Section::make($label)->statePath($prefix)->columns()->schema([
            TextInput::make('name')->label('Contact name')->maxLength(200),
            TextInput::make('company_name')->label('Company')->maxLength(200),
            TextInput::make('address_line_1')->maxLength(200)->columnSpanFull(),
            TextInput::make('address_line_2')->maxLength(200)->columnSpanFull(),
            TextInput::make('city')->maxLength(200),
            Select::make('state_code')->label('State or territory')->options($states)->searchable()->live(),
            TextInput::make('postal_code')->maxLength(200),
            TextInput::make('country_code')->label('Country code')->length(2)->live(onBlur: true),
            ...($withGstin ? [TextInput::make('gstin')->label('Buyer GSTIN')->length(15)->live(onBlur: true)] : []),
        ]);
    }

    private static function amount(string $field, string $label): TextInput
    {
        return TextInput::make($field)->label($label)->numeric()->minValue(0)
            ->maxValue(999999999999.99)->step('0.01')->prefix('₹')->live(onBlur: true);
    }

    private static function suggestion(Get $get): string
    {
        try {
            $result = app(PlaceOfSupplyResolver::class)->suggest(
                (string) $get('supplier_gstin'),
                self::normalizeAddress((array) $get('bill_to')),
                self::normalizeAddress((array) $get('ship_to')),
                TaxTreatment::tryFrom((string) self::enumValue($get('supply_case'))),
            );

            return implode(' · ', array_filter([$result['treatment']?->getLabel(), $result['basis']]));
        } catch (ValidationException $exception) {
            return $exception->getMessage();
        }
    }

    private static function totals(Quotation $quotation, Get $get): string
    {
        $header = self::normalizeHeader((array) $get('header'));
        $lines = array_values((array) $get('lines'));
        $charges = self::normalizeCharges((array) $get('charges'));
        if (blank($header['tax_treatment'] ?? null) || blank($lines[0]['response_line_id'] ?? null)) {
            return 'Choose the treatment and a supplier response to see the totals.';
        }

        try {
            $totals = app(OfferBuilder::class)->preview(self::actor(), $quotation, $header, $lines, $charges)['totals'];
        } catch (ValidationException $exception) {
            return $exception->getMessage();
        } catch (AuthorizationException) {
            return 'You need permission to override the suggested prices or tax treatment.';
        }

        $labels = [
            'subtotal' => 'Subtotal',
            'taxable_value' => 'Taxable value',
            'cgst_amount' => 'CGST',
            'sgst_amount' => 'SGST',
            'utgst_amount' => 'UTGST',
            'igst_amount' => 'IGST',
            'round_off' => 'Rounding',
            'grand_total' => 'Total',
            'total_vendor_cost' => 'Supplier cost',
            'margin_amount' => 'Margin',
        ];

        return collect($labels)->filter(fn (string $label, string $key): bool => array_key_exists($key, $totals))
            ->map(fn (string $label, string $key): string => "$label  ₹{$totals[$key]}")->implode("\n");
    }

    /** @return Builder<QuotationResponseLine> */
    private static function sources(Quotation $quotation): Builder
    {
        return QuotationResponseLine::query()->whereHas('response', fn ($query) => $query->where('is_current', true)
            ->where('valid_until', '>', today()->toDateString())
            ->whereHas('request', fn ($request) => $request->where('quotation_id', $quotation->id)
                ->where('status', VendorRequestStatus::Responded)->whereHas('vendor', fn ($vendor) => $vendor->where('status', VendorStatus::Approved))))
            ->with(['requestItem', 'response.request.vendor:id,company_name']);
    }

    /** @return array<int, string> */
    private static function sourceOptions(Quotation $quotation, string $search): array
    {
        Gate::authorize('buildOffer', $quotation);

        return self::sources($quotation)
            ->where(fn ($query) => $query
                ->whereHas('requestItem', fn ($item) => $item->where('product_name', 'ilike', '%'.$search.'%'))
                ->orWhereHas('response.request.vendor', fn ($vendor) => $vendor->where('company_name', 'ilike', '%'.$search.'%')))
            ->orderBy('id')->limit(50)->get()
            ->mapWithKeys(fn (QuotationResponseLine $line): array => [$line->id => self::sourceLabel($line)])->all();
    }

    private static function sourceOption(Quotation $quotation, mixed $value): ?string
    {
        Gate::authorize('buildOffer', $quotation);
        $line = self::sources($quotation)->whereKey((int) $value)->first();

        return $line === null ? null : self::sourceLabel($line);
    }

    private static function sourceLabel(QuotationResponseLine $line): string
    {
        $product = $line->requestItem->product_name ?? 'Sourcing request';
        $supplier = $line->response->request->vendor->company_name ?? 'Supplier';
        $validUntil = $line->response?->valid_until->toFormattedDateString();

        return $product.' · '.$supplier.($validUntil === null ? '' : ' · Valid through '.$validUntil);
    }

    /**
     * @param  array<string, mixed>  $header
     * @return array<string, mixed>
     */
    private static function normalizeHeader(array $header): array
    {
        $header['tax_treatment'] = self::enumValue($header['tax_treatment'] ?? null);
        $header['supply_case'] = self::enumValue($header['supply_case'] ?? null);
        $header['place_of_supply_state_code'] = self::stateCode($header['place_of_supply_state_code'] ?? null);
        $header['bill_to'] = self::normalizeAddress((array) ($header['bill_to'] ?? []));
        $header['ship_to'] = self::normalizeAddress((array) ($header['ship_to'] ?? []));

        return $header;
    }

    /**
     * @param  array<string, mixed>  $address
     * @return array<string, mixed>
     */
    private static function normalizeAddress(array $address): array
    {
        $address['state_code'] = self::stateCode($address['state_code'] ?? null);

        return $address;
    }

    /**
     * @param  array<mixed>  $charges
     * @return list<array<string, mixed>>
     */
    private static function normalizeCharges(array $charges): array
    {
        return array_values(array_map(function (mixed $charge): array {
            $row = is_array($charge) ? $charge : [];
            $row['kind'] = self::enumValue($row['kind'] ?? null);

            return $row;
        }, $charges));
    }

    private static function enumValue(mixed $value): ?string
    {
        if ($value instanceof BackedEnum) {
            return (string) $value->value;
        }

        if (! is_scalar($value)) {
            return null;
        }

        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }

    private static function stateCode(mixed $value): ?string
    {
        $normalized = self::enumValue($value);
        if ($normalized === null) {
            return null;
        }

        return ctype_digit($normalized) ? str_pad($normalized, 2, '0', STR_PAD_LEFT) : $normalized;
    }

    private static function actor(): User
    {
        $actor = auth()->user();
        abort_unless($actor instanceof User, 403);

        return $actor;
    }
}

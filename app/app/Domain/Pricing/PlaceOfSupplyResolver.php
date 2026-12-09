<?php

namespace App\Domain\Pricing;

use App\Enums\TaxTreatment;
use App\Settings\TaxSettings;
use Illuminate\Validation\ValidationException;

/** Suggests the offer treatment from the configured registration and the facts supplied by the reviewer. */
final class PlaceOfSupplyResolver
{
    public function __construct(private readonly TaxSettings $settings) {}

    /**
     * @param  array{state_code?: ?string, country_code?: ?string, gstin?: ?string}  $billTo
     * @param  array{state_code?: ?string, country_code?: ?string}  $shipTo
     * @return array{treatment: ?TaxTreatment, state_code: ?string, basis: string}
     */
    public function suggest(string $gstin, array $billTo, array $shipTo, ?TaxTreatment $supplyCase = null): array
    {
        $gstin = strtoupper(trim($gstin));
        $registration = collect($this->settings->registrations)->firstWhere('gstin', $gstin);
        if ($gstin !== '' && $registration === null) {
            throw ValidationException::withMessages(['supplier_gstin' => 'Select a GST registration from the marketplace tax profile.']);
        }

        $billCountry = strtoupper($billTo['country_code'] ?? 'IN');
        $shipCountry = strtoupper($shipTo['country_code'] ?? 'IN');
        $billState = $this->billToState($billTo, $billCountry);
        $shipState = $shipCountry === 'IN' ? ($shipTo['state_code'] ?? null) : null;
        $preferBillTo = $this->settings->place_of_supply_strategy === 'bill_to_state';
        $state = $preferBillTo ? $billState : $shipState;
        $state = isset($this->settings->states[$state ?? '']) ? $state : null;

        if ($supplyCase !== null) {
            return $this->specialCase($supplyCase, $state, $shipCountry);
        }

        if ($registration === null || $state === null || $shipCountry !== 'IN' || $billCountry !== 'IN') {
            return [
                'treatment' => null,
                'state_code' => $state,
                'basis' => 'Review the marketplace registration, billing address, shipping address and any special supply status before choosing a treatment.',
            ];
        }

        $treatment = match (true) {
            $registration['state_code'] !== $state => TaxTreatment::InterState,
            $this->settings->states[$state]['utgst'] => TaxTreatment::IntraStateUnionTerritory,
            default => TaxTreatment::IntraState,
        };
        $basis = $preferBillTo ? 'Configured bill-to state strategy' : 'Configured ship-to state strategy';

        return [
            'treatment' => $treatment,
            'state_code' => $state,
            'basis' => "$basis. Place of supply: $state. Marketplace registration state: {$registration['state_code']}.",
        ];
    }

    /** @param array{state_code?: ?string, country_code?: ?string, gstin?: ?string} $billTo */
    private function billToState(array $billTo, string $country): ?string
    {
        if ($country !== 'IN') {
            return null;
        }

        $state = $billTo['state_code'] ?? null;
        $gstin = strtoupper($billTo['gstin'] ?? '');
        if ($gstin === '') {
            return $state;
        }
        if (preg_match('/^([0-9]{2})[A-Z0-9]{13}$/D', $gstin, $matches) !== 1
            || ($state !== null && $state !== $matches[1])) {
            throw ValidationException::withMessages(['bill_to' => 'Check that the bill-to state matches the GSTIN.']);
        }

        return $matches[1];
    }

    /** @return array{treatment: TaxTreatment, state_code: ?string, basis: string} */
    private function specialCase(TaxTreatment $supplyCase, ?string $state, string $shipCountry): array
    {
        $basis = match ($supplyCase) {
            TaxTreatment::ExportUnderLut, TaxTreatment::ExportWithIgst => $shipCountry !== 'IN'
                ? 'The reviewer identified an export and selected its tax treatment.' : null,
            TaxTreatment::SezUnderLut, TaxTreatment::SezWithIgst => $shipCountry === 'IN' && $state !== null
                ? 'The reviewer identified a qualifying SEZ supply and selected its tax treatment.' : null,
            TaxTreatment::Exempt => 'The reviewer identified the supply as exempt or nil-rated.',
            default => null,
        };
        if ($basis === null) {
            throw ValidationException::withMessages(['supply_case' => 'Check the supply case and destination before confirming this treatment.']);
        }

        return [
            'treatment' => $supplyCase,
            'state_code' => $shipCountry === 'IN' ? $state : null,
            'basis' => $basis,
        ];
    }
}

<?php

use App\Domain\Pricing\AmountInWords;
use App\Domain\Pricing\GstCalculator;
use App\Domain\Pricing\PlaceOfSupplyResolver;
use App\Enums\TaxTreatment;
use App\Settings\TaxSettings;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

uses(TestCase::class);

it('applies the configured place-of-supply strategy and registration', function (): void {
    $registrations = [
        ['gstin' => '33ABCDE1234F1Z5', 'state_code' => '33', 'label' => 'Tamil Nadu'],
        ['gstin' => '04ABCDE1234F1Z5', 'state_code' => '04', 'label' => 'Chandigarh'],
    ];
    $settings = new TaxSettings([
        'registrations' => $registrations,
        'states' => ['33' => ['name' => 'Tamil Nadu', 'utgst' => false], '04' => ['name' => 'Chandigarh', 'utgst' => true]],
        'gst_rates' => ['0', '5', '18', '40'],
        'default_gst_rate' => '18',
        'place_of_supply_strategy' => 'bill_to_state',
        'prices_include_gst' => false,
    ]);
    $resolver = new PlaceOfSupplyResolver($settings);
    $billTo = ['country_code' => 'IN', 'gstin' => '33ABCDE1234F1Z5'];
    $shipTo = ['country_code' => 'IN', 'state_code' => '04'];

    expect($resolver->suggest($registrations[0]['gstin'], $billTo, $shipTo))
        ->toMatchArray(['treatment' => TaxTreatment::IntraState, 'state_code' => '33']);

    $settings->place_of_supply_strategy = 'ship_to_state';
    expect($resolver->suggest($registrations[0]['gstin'], $billTo, $shipTo))
        ->toMatchArray(['treatment' => TaxTreatment::InterState, 'state_code' => '04'])
        ->and($resolver->suggest($registrations[1]['gstin'], $billTo, $shipTo))
        ->toMatchArray(['treatment' => TaxTreatment::IntraStateUnionTerritory, 'state_code' => '04']);
});

it('requires an explicit supply case for export and validates it against the addresses', function (): void {
    $settings = new TaxSettings([
        'registrations' => [['gstin' => '33ABCDE1234F1Z5', 'state_code' => '33', 'label' => 'Tamil Nadu']],
        'states' => ['33' => ['name' => 'Tamil Nadu', 'utgst' => false]],
        'gst_rates' => ['0', '5', '18', '40'],
        'default_gst_rate' => '18',
        'place_of_supply_strategy' => 'bill_to_state',
        'prices_include_gst' => false,
    ]);
    $resolver = new PlaceOfSupplyResolver($settings);
    $registration = '33ABCDE1234F1Z5';
    $billTo = ['state_code' => '33', 'country_code' => 'IN'];
    $shipTo = ['country_code' => 'SG'];

    expect($resolver->suggest($registration, $billTo, $shipTo)['treatment'])->toBeNull()
        ->and($resolver->suggest($registration, $billTo, $shipTo, TaxTreatment::ExportUnderLut))
        ->toMatchArray(['treatment' => TaxTreatment::ExportUnderLut, 'state_code' => null])
        ->and($resolver->suggest($registration, $billTo, $billTo, TaxTreatment::SezWithIgst))
        ->toMatchArray(['treatment' => TaxTreatment::SezWithIgst, 'state_code' => '33'])
        ->and(fn () => $resolver->suggest($registration, $billTo, $billTo, TaxTreatment::ExportUnderLut))
        ->toThrow(ValidationException::class)
        ->and(fn () => $resolver->suggest($registration, [...$billTo, 'gstin' => '04ABCDE1234F1Z5'], $billTo))
        ->toThrow(ValidationException::class);
});

it('computes accurate component GST, charge GST and rupee rounding', function (): void {
    $calculator = new GstCalculator;
    $lines = [['amount' => '100.25', 'gst_rate' => '18'], ['amount' => '10.00', 'gst_rate' => '0']];
    $charges = [['amount' => '25.50'], ['amount' => '5.00', 'gst_rate' => '5']];

    expect($calculator->calculate(TaxTreatment::IntraState, $lines, $charges))
        ->toBe([
            'subtotal' => '140.75',
            'taxable_value' => '130.75',
            'cgst_amount' => '11.45',
            'sgst_amount' => '11.44',
            'utgst_amount' => '0.00',
            'igst_amount' => '0.00',
            'round_off' => '0.36',
            'grand_total' => '164.00',
        ])
        ->and($calculator->calculate(TaxTreatment::IntraStateUnionTerritory, $lines, $charges))
        ->toMatchArray(['cgst_amount' => '11.45', 'sgst_amount' => '0.00', 'utgst_amount' => '11.44'])
        ->and($calculator->calculate(TaxTreatment::InterState, $lines, $charges))
        ->toMatchArray(['cgst_amount' => '0.00', 'igst_amount' => '22.89'])
        ->and($calculator->calculate(TaxTreatment::ExportWithIgst, $lines, $charges))
        ->toMatchArray(['igst_amount' => '22.89'])
        ->and($calculator->calculate(TaxTreatment::ExportUnderLut, $lines, $charges))
        ->toMatchArray(['taxable_value' => '130.75', 'igst_amount' => '0.00', 'grand_total' => '141.00'])
        ->and($calculator->calculate(TaxTreatment::Exempt, $lines, $charges))
        ->toMatchArray(['taxable_value' => '0.00', 'igst_amount' => '0.00', 'grand_total' => '141.00']);
});

it('separates included GST from the entered price without adding tax twice', function (): void {
    $calculator = new GstCalculator;

    expect($calculator->calculate(TaxTreatment::InterState, [['amount' => '118.00', 'gst_rate' => '18']], pricesIncludeGst: true))
        ->toMatchArray(['subtotal' => '100.00', 'igst_amount' => '18.00', 'round_off' => '0.00', 'grand_total' => '118.00']);
});

it('renders whole amounts and paise in Indian numbering', function (): void {
    $words = new AmountInWords;

    expect($words->format('12345678.09'))->toBe('Rupees One Crore Twenty Three Lakh Forty Five Thousand Six Hundred Seventy Eight and Nine Paise Only')
        ->and($words->format('100000.00'))->toBe('Rupees One Lakh Only')
        ->and($words->format('1.01'))->toBe('Rupee One and One Paisa Only')
        ->and($words->format('0'))->toBe('Rupees Zero Only');
});

<?php

use App\Domain\Pricing\AmountInWords;
use App\Domain\Pricing\GstCalculator;
use App\Domain\Pricing\MarkupResolver;
use App\Domain\Pricing\PlaceOfSupplyResolver;
use App\Domain\Pricing\PriceCalculator;
use App\Enums\TaxTreatment;
use App\Settings\CatalogSettings;
use App\Settings\TaxSettings;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

uses(TestCase::class);

it('rejects totals outside the supported rupee range', function (string $amount): void {
    expect(fn () => (new AmountInWords)->format($amount))->toThrow(InvalidArgumentException::class);
})->with(['-0.01', '1000000000000.00']);

it('rejects invalid decimal inputs and out-of-range GST rates', function (string $amount, string $rate, string $field): void {
    expect(fn () => (new GstCalculator)->calculate(TaxTreatment::InterState, [['amount' => $amount, 'gst_rate' => $rate]]))
        ->toThrow(function (ValidationException $error) use ($field): void {
            expect($error->errors())->toHaveKey($field);
        });
})->with([['0.001', '5', 'amount'], ['1', '-1', 'gst_rate'], ['1', '100.01', 'gst_rate']]);

it('allows a 100 percent rate and rounds a half rupee up', function (): void {
    expect((new GstCalculator)->calculate(TaxTreatment::InterState, [['amount' => '0.25', 'gst_rate' => '100']]))
        ->toMatchArray(['igst_amount' => '0.25', 'round_off' => '0.50', 'grand_total' => '1.00']);
});

it('rounds the price after applying percentage and fixed markup', function (): void {
    $calculator = new PriceCalculator(new MarkupResolver, new CatalogSettings([
        'price_rounding_increment' => '0.50', 'show_indicative_prices_publicly' => true,
    ]));

    expect($calculator->unitPrice('10.00', '10', '0.25'))->toBe('11.50');
});

it('checks registration and domestic supply cases against foreign billing facts', function (): void {
    $resolver = new PlaceOfSupplyResolver(new TaxSettings([
        'registrations' => [], 'states' => [], 'place_of_supply_strategy' => 'bill_to_state',
        'gst_rates' => ['0'], 'default_gst_rate' => '0', 'prices_include_gst' => false,
    ]));
    $foreign = ['country_code' => 'SG', 'state_code' => '33'];

    expect(fn () => $resolver->suggest('UNKNOWN', [], []))->toThrow(ValidationException::class)
        ->and(fn () => $resolver->suggest('', $foreign, [], TaxTreatment::IntraState))->toThrow(ValidationException::class)
        ->and($resolver->suggest('', $foreign, [], TaxTreatment::Exempt))
        ->toMatchArray(['state_code' => null, 'treatment' => TaxTreatment::Exempt]);
});

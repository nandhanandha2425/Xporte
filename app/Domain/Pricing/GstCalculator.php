<?php

namespace App\Domain\Pricing;

use App\Enums\TaxTreatment;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Validation\ValidationException;

final class GstCalculator
{
    /**
     * @param  list<array{amount: string, gst_rate: string}>  $lines
     * @param  list<array{amount: string, gst_rate?: ?string}>  $charges
     * @return array{subtotal: string, taxable_value: string, cgst_amount: string, sgst_amount: string, utgst_amount: string, igst_amount: string, round_off: string, grand_total: string}
     */
    public function calculate(TaxTreatment $treatment, array $lines, array $charges = [], bool $pricesIncludeGst = false): array
    {
        $lineRates = array_column($lines, 'gst_rate');
        $defaultChargeRate = $lineRates[0] ?? '0';
        $subtotal = BigDecimal::zero();
        $taxable = BigDecimal::zero();
        $totalTax = BigDecimal::zero();
        $noTax = in_array($treatment, [TaxTreatment::ExportUnderLut, TaxTreatment::SezUnderLut, TaxTreatment::Exempt], true);

        foreach ([...$lines, ...$charges] as $row) {
            $amount = $this->decimal($row['amount'], 'amount');
            $rate = $this->decimal($row['gst_rate'] ?? $defaultChargeRate, 'gst_rate');
            if ($rate->isGreaterThan(100)) {
                throw ValidationException::withMessages(['gst_rate' => 'Use a GST rate between 0 and 100%.']);
            }

            $tax = $noTax ? BigDecimal::zero() : $amount->multipliedBy($rate)
                ->dividedBy($pricesIncludeGst ? $rate->plus(100) : 100, 2, RoundingMode::HalfUp);
            $beforeTax = $pricesIncludeGst ? $amount->minus($tax) : $amount;
            $subtotal = $subtotal->plus($beforeTax);
            if ($treatment !== TaxTreatment::Exempt && ! $rate->isZero()) {
                $taxable = $taxable->plus($beforeTax);
            }
            $totalTax = $totalTax->plus($tax);
        }

        $intraState = in_array($treatment, [TaxTreatment::IntraState, TaxTreatment::IntraStateUnionTerritory], true);
        // Allocate an odd paise to CGST so the component amounts still sum to the calculated GST.
        $central = $intraState ? $totalTax->dividedBy(2, 2, RoundingMode::HalfUp) : BigDecimal::zero();
        $local = $intraState ? $totalTax->minus($central) : BigDecimal::zero();
        $beforeRounding = $subtotal->plus($totalTax);
        $total = $beforeRounding->toScale(0, RoundingMode::HalfUp);

        return [
            'subtotal' => (string) $subtotal->toScale(2),
            'taxable_value' => (string) $taxable->toScale(2),
            'cgst_amount' => (string) $central->toScale(2),
            'sgst_amount' => $treatment === TaxTreatment::IntraState ? (string) $local->toScale(2) : '0.00',
            'utgst_amount' => $treatment === TaxTreatment::IntraStateUnionTerritory ? (string) $local->toScale(2) : '0.00',
            'igst_amount' => $intraState ? '0.00' : (string) $totalTax->toScale(2),
            'round_off' => (string) $total->minus($beforeRounding)->toScale(2),
            'grand_total' => (string) $total->toScale(2),
        ];
    }

    private function decimal(string $amount, string $field): BigDecimal
    {
        if (preg_match('/^\d{1,12}(?:\.\d{1,2})?$/D', $amount) !== 1) {
            throw ValidationException::withMessages([$field => 'Use a non-negative decimal amount with at most two decimal places.']);
        }

        return BigDecimal::of($amount);
    }
}

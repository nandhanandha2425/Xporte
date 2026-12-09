<?php

namespace App\Domain\Pricing;

use Brick\Math\BigDecimal;
use InvalidArgumentException;

final class AmountInWords
{
    private const array SMALL = [
        'Zero', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten',
        'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen',
    ];

    private const array TENS = [2 => 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];

    public function format(string $amount): string
    {
        $value = BigDecimal::of($amount)->toScale(2);
        if ($value->isNegative() || $value->isGreaterThan('999999999999.99')) {
            throw new InvalidArgumentException('The offer total is outside the supported range.');
        }
        [$rupees, $paise] = explode('.', (string) $value);
        $rupeeLabel = (int) $rupees === 1 ? 'Rupee' : 'Rupees';
        $words = $rupeeLabel.' '.$this->number((int) $rupees);
        if ((int) $paise > 0) {
            $words .= ' and '.$this->number((int) $paise).((int) $paise === 1 ? ' Paisa' : ' Paise');
        }

        return $words.' Only';
    }

    private function number(int $value): string
    {
        foreach ([10_000_000 => 'Crore', 100_000 => 'Lakh', 1000 => 'Thousand', 100 => 'Hundred'] as $scale => $label) {
            if ($value >= $scale) {
                $rest = $value % $scale;

                return $this->number(intdiv($value, $scale)).' '.$label.($rest > 0 ? ' '.$this->number($rest) : '');
            }
        }
        if ($value < 20) {
            return self::SMALL[$value];
        }

        return self::TENS[intdiv($value, 10)].($value % 10 > 0 ? ' '.self::SMALL[$value % 10] : '');
    }
}

<?php

namespace App\Domain\Pricing;

use App\Models\ProductOffering;
use App\Settings\CatalogSettings;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use LogicException;
use SensitiveParameter;

final class PriceCalculator
{
    public function __construct(
        private readonly MarkupResolver $rules,
        private readonly CatalogSettings $settings,
    ) {}

    public function unitPrice(
        #[SensitiveParameter] ?string $vendorPrice,
        string $percent = '0',
        string $fixed = '0',
    ): ?string {
        if ($vendorPrice === null) {
            return null;
        }

        $multiplier = BigDecimal::of($percent)->dividedByExact(100)->plus(1);
        $increment = BigDecimal::of($this->settings->price_rounding_increment);
        if ($increment->isLessThanOrEqualTo(0)) {
            throw new LogicException('Price rounding increment must be positive.');
        }
        $unrounded = BigDecimal::of($vendorPrice)->multipliedBy($multiplier)->plus($fixed);

        return (string) $unrounded->dividedBy($increment, 0, RoundingMode::HalfUp)->multipliedBy($increment)->toScale(2, RoundingMode::HalfUp);
    }

    /**
     * Only customer amounts and quantities are returned for the catalog projection.
     *
     * @return array{
     *     price_min: ?string, price_max: ?string, sample_price: ?string,
     *     price_tiers: list<array{min_qty: int, max_qty: ?int, unit_price: string}>
     * }
     */
    public function forOffering(ProductOffering $offering): array
    {
        $offering->loadMissing(['revision', 'priceTiers']);
        $revision = $offering->revision ?? throw new LogicException('An offering requires a revision.');
        $rule = $this->rules->resolve(
            $offering->offering_type,
            productId: $revision->product_id,
            vendorId: $offering->vendor_id,
            categoryId: $revision->category_id,
        );

        $price = fn (?string $value): ?string => $this->unitPrice($value, $rule->percent ?? '0', $rule->fixed_amount ?? '0');
        $tiers = [];
        foreach ($offering->priceTiers->sortBy('min_qty') as $tier) {
            $tiers[] = [
                'min_qty' => $tier->min_qty,
                'max_qty' => $tier->max_qty,
                'unit_price' => $price($tier->vendor_unit_price) ?? throw new LogicException('Price tier requires a unit price.'),
            ];
        }

        return [
            'price_min' => $price($offering->vendor_price_min),
            'price_max' => $price($offering->vendor_price_max),
            'sample_price' => $offering->sample_available ? $price($offering->sample_vendor_price) : null,
            'price_tiers' => $tiers,
        ];
    }
}

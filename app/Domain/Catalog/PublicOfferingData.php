<?php

namespace App\Domain\Catalog;

use App\Enums\OfferingType;
use App\Enums\StockStatus;
use App\Models\Catalog\CatalogProductOffering;
use Carbon\CarbonInterface;

/**
 * One offering (Custom Manufacturing, Pre-Order or Ready to Ship) with customer prices only (docs/plan.md §4, §7).
 *
 * The JSON lists in the catalog copy are re-built key by key, so a stray key written by the projector can never
 * reach a page. With "Show indicative prices publicly" switched off (v2.1 #1) every price is null and the price
 * tiers are left out: the page shows "Price on request".
 */
final readonly class PublicOfferingData
{
    /**
     * @param  list<array{min_qty: int, max_qty: ?int, unit_price: string}>  $priceTiers
     * @param  list<array{kind: string, description: string, extra_charge: ?string}>  $customizations
     */
    public function __construct(
        public OfferingType $type,
        public ?string $priceMin,
        public ?string $priceMax,
        public array $priceTiers,
        public int $moq,
        public ?int $leadTimeMinDays,
        public ?int $leadTimeMaxDays,
        public bool $sampleAvailable,
        public ?string $samplePrice,
        public ?int $customizationMoq,
        public array $customizations,
        public ?string $availableFrom,
        public ?string $estimatedDeliveryDate,
        public ?string $productionSpecs,
        public ?int $packageQuantity,
        public ?StockStatus $stockStatus,
        public ?int $availableQuantity,
        public ?int $remainingCapacity,
        public ?int $monthlyCapacity,
    ) {}

    public static function fromModel(CatalogProductOffering $offering, bool $showPrices): self
    {
        $tiers = [];
        if ($showPrices) {
            foreach ((array) $offering->price_tiers as $tier) {
                if (is_array($tier) && isset($tier['min_qty'], $tier['unit_price'])) {
                    $tiers[] = [
                        'min_qty' => (int) $tier['min_qty'],
                        'max_qty' => isset($tier['max_qty']) ? (int) $tier['max_qty'] : null,
                        'unit_price' => (string) $tier['unit_price'],
                    ];
                }
            }
        }

        $customizations = [];
        foreach ((array) $offering->customizations as $option) {
            if (is_array($option) && isset($option['kind'], $option['description'])) {
                $customizations[] = [
                    'kind' => (string) $option['kind'],
                    'description' => (string) $option['description'],
                    'extra_charge' => $showPrices && isset($option['extra_charge']) ? (string) $option['extra_charge'] : null,
                ];
            }
        }

        return new self(
            type: $offering->offering_type,
            priceMin: $showPrices ? $offering->price_min : null,
            priceMax: $showPrices ? $offering->price_max : null,
            priceTiers: $tiers,
            moq: (int) $offering->moq,
            leadTimeMinDays: $offering->lead_time_min_days,
            leadTimeMaxDays: $offering->lead_time_max_days,
            sampleAvailable: (bool) $offering->sample_available,
            samplePrice: $showPrices ? $offering->sample_price : null,
            customizationMoq: $offering->customization_moq,
            customizations: $customizations,
            availableFrom: self::date($offering->available_from),
            estimatedDeliveryDate: self::date($offering->estimated_delivery_date),
            productionSpecs: $offering->production_specs,
            packageQuantity: $offering->package_quantity,
            stockStatus: $offering->stock_status,
            availableQuantity: $offering->available_quantity,
            remainingCapacity: $offering->remaining_capacity,
            monthlyCapacity: $offering->monthly_capacity,
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'type' => $this->type->value,
            'type_label' => $this->type->getLabel(),
            'price_min' => $this->priceMin,
            'price_max' => $this->priceMax,
            'price_tiers' => $this->priceTiers,
            'moq' => $this->moq,
            'lead_time_min_days' => $this->leadTimeMinDays,
            'lead_time_max_days' => $this->leadTimeMaxDays,
            'sample_available' => $this->sampleAvailable,
            'sample_price' => $this->samplePrice,
            'customization_moq' => $this->customizationMoq,
            'customizations' => $this->customizations,
            'available_from' => $this->availableFrom,
            'estimated_delivery_date' => $this->estimatedDeliveryDate,
            'production_specs' => $this->productionSpecs,
            'package_quantity' => $this->packageQuantity,
            'stock_status' => $this->stockStatus?->value,
            'available_quantity' => $this->availableQuantity,
            'remaining_capacity' => $this->remainingCapacity,
            'monthly_capacity' => $this->monthlyCapacity,
        ];
    }

    private static function date(mixed $value): ?string
    {
        return $value instanceof CarbonInterface ? $value->toDateString() : null;
    }
}

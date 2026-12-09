<?php

namespace App\Domain\Catalog;

use App\Domain\Pricing\MarkupResolver;
use App\Domain\Pricing\PriceCalculator;
use App\Enums\InventoryKind;
use App\Enums\OfferingType;
use App\Enums\StockStatus;
use App\Models\Product;
use App\Models\ProductInventory;
use App\Models\ProductOffering;
use App\Models\ProductOfferingControl;
use App\Models\ProductRevision;
use App\Models\Vendor;
use Brick\Math\BigDecimal;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Shared projection math for active product offerings, marked-up customer pricing, customizations and stock status.
 * Used identically by CatalogProjector (live catalog copy) and PreviewProductBuilder (private revision preview).
 */
final class OfferingProjector
{
    public function __construct(
        private readonly PriceCalculator $prices,
        private readonly MarkupResolver $markups,
    ) {}

    /**
     * @param  Collection<string, ProductOfferingControl>  $controls
     * @param  Collection<string, Collection<int, ProductInventory>>  $inventoryByType
     * @return array{
     *     dtos: list<PublicOfferingData>,
     *     rows: list<array<string, mixed>>,
     *     offering_types: list<string>,
     *     price_min: ?string,
     *     price_max: ?string,
     *     min_moq: ?int,
     *     min_lead_time_days: ?int,
     *     sample_available: bool,
     *     customization_available: bool,
     *     in_stock: bool,
     * }
     */
    public function project(
        Product $product,
        Vendor $vendor,
        ProductRevision $revision,
        Collection $controls,
        Collection $inventoryByType,
    ): array {
        $activeOfferings = $revision->offerings
            ->reject(function (ProductOffering $offering) use ($controls): bool {
                $control = $controls->get($offering->offering_type->value);

                return $control instanceof ProductOfferingControl && $control->is_paused;
            })
            ->values();

        $dtos = [];
        $rows = [];
        $offeringTypes = [];
        $pricesMin = [];
        $pricesMax = [];
        $moqs = [];
        $leadTimes = [];
        $sampleAvailable = false;
        $customizationAvailable = false;
        $inStock = false;

        foreach ($activeOfferings as $offering) {
            $type = $offering->offering_type;
            $offeringTypes[] = $type->value;
            $priced = $this->prices->forOffering($offering);
            $rule = $this->markups->resolve($type, productId: $product->id, vendorId: $vendor->id, categoryId: $revision->category_id);

            if ($priced['price_min'] !== null) {
                $pricesMin[] = $priced['price_min'];
            }
            if ($priced['price_max'] !== null) {
                $pricesMax[] = $priced['price_max'];
            } elseif ($priced['price_min'] !== null) {
                $pricesMax[] = $priced['price_min'];
            }
            $moqs[] = $offering->moq;
            if ($offering->lead_time_min_days !== null) {
                $leadTimes[] = $offering->lead_time_min_days;
            }
            if ($offering->sample_available) {
                $sampleAvailable = true;
            }

            $customizations = [];
            foreach ($offering->customizations->sortBy(['sort_order', 'id']) as $custom) {
                $customizationAvailable = true;
                $customizations[] = [
                    'kind' => $custom->kind->value,
                    'description' => $custom->description,
                    'extra_charge' => $custom->vendor_extra_charge === null
                        ? null
                        : $this->prices->unitPrice((string) $custom->vendor_extra_charge, $rule->percent ?? '0', $rule->fixed_amount ?? '0'),
                ];
            }
            if ($offering->customization_moq !== null) {
                $customizationAvailable = true;
            }

            $stock = $this->resolveStock($type, $inventoryByType->get($type->value, collect()), $offering);
            if (in_array($stock['stock_status'], [StockStatus::InStock, StockStatus::LowStock, StockStatus::PreOrderOpen, StockStatus::MadeToOrder], true)) {
                $inStock = true;
            }

            $availableFrom = $stock['available_from']?->toDateString() ?? $offering->available_from?->toDateString();
            $estimatedDelivery = $offering->estimated_delivery_date?->toDateString();

            $dtos[] = new PublicOfferingData(
                type: $type,
                priceMin: $priced['price_min'],
                priceMax: $priced['price_max'],
                priceTiers: $priced['price_tiers'],
                moq: $offering->moq,
                leadTimeMinDays: $offering->lead_time_min_days,
                leadTimeMaxDays: $offering->lead_time_max_days,
                sampleAvailable: $offering->sample_available,
                samplePrice: $priced['sample_price'],
                customizationMoq: $offering->customization_moq,
                customizations: $customizations,
                availableFrom: $availableFrom,
                estimatedDeliveryDate: $estimatedDelivery,
                productionSpecs: $offering->production_specs,
                packageQuantity: $offering->package_quantity,
                stockStatus: $stock['stock_status'],
                availableQuantity: $stock['available_quantity'],
                remainingCapacity: $stock['remaining_capacity'],
                monthlyCapacity: $stock['monthly_capacity'],
            );

            $rows[] = [
                'product_id' => $product->id,
                'offering_type' => $type->value,
                'price_min' => $priced['price_min'],
                'price_max' => $priced['price_max'],
                'price_tiers' => json_encode($priced['price_tiers'], JSON_THROW_ON_ERROR),
                'moq' => $offering->moq,
                'lead_time_min_days' => $offering->lead_time_min_days,
                'lead_time_max_days' => $offering->lead_time_max_days,
                'sample_available' => $offering->sample_available,
                'sample_price' => $priced['sample_price'],
                'customization_moq' => $offering->customization_moq,
                'customizations' => json_encode($customizations, JSON_THROW_ON_ERROR),
                'available_from' => $availableFrom,
                'estimated_delivery_date' => $estimatedDelivery,
                'production_specs' => $offering->production_specs,
                'package_quantity' => $offering->package_quantity,
                'stock_status' => $stock['stock_status']->value,
                'available_quantity' => $stock['available_quantity'],
                'remaining_capacity' => $stock['remaining_capacity'],
                'monthly_capacity' => $stock['monthly_capacity'],
                'updated_at' => now(),
            ];
        }

        return [
            'dtos' => $dtos,
            'rows' => $rows,
            'offering_types' => $offeringTypes,
            'price_min' => $this->decimalBoundary($pricesMin, min: true),
            'price_max' => $this->decimalBoundary($pricesMax, min: false),
            'min_moq' => $moqs === [] ? null : min($moqs),
            'min_lead_time_days' => $leadTimes === [] ? null : min($leadTimes),
            'sample_available' => $sampleAvailable,
            'customization_available' => $customizationAvailable,
            'in_stock' => $inStock,
        ];
    }

    /**
     * @param  Collection<int, ProductInventory>  $rows
     * @return array{stock_status: StockStatus, available_quantity: ?int, remaining_capacity: ?int, monthly_capacity: ?int, available_from: ?CarbonInterface}
     */
    private function resolveStock(OfferingType $type, Collection $rows, ProductOffering $offering): array
    {
        return match ($type) {
            OfferingType::ReadyToShip => (function () use ($rows): array {
                $stockRows = $rows->where('kind', InventoryKind::Stock);
                $qty = (int) $stockRows->sum('quantity');
                $threshold = $stockRows->whereNotNull('low_stock_threshold')->min('low_stock_threshold');
                $status = match (true) {
                    $stockRows->isEmpty() || $qty <= 0 => StockStatus::OutOfStock,
                    $threshold !== null && $qty <= (int) $threshold => StockStatus::LowStock,
                    default => StockStatus::InStock,
                };

                return [
                    'stock_status' => $status,
                    'available_quantity' => $qty,
                    'remaining_capacity' => null,
                    'monthly_capacity' => null,
                    'available_from' => null,
                ];
            })(),
            OfferingType::PreOrder => (function () use ($rows, $offering): array {
                $capRows = $rows->where('kind', InventoryKind::PreOrderCapacity);
                $qty = $capRows->isEmpty() ? null : (int) $capRows->sum('quantity');
                $from = $capRows->pluck('available_from')->filter()->sort()->first() ?? $offering->available_from;
                $status = ($qty !== null && $qty <= 0) ? StockStatus::PreOrderFull : StockStatus::PreOrderOpen;

                return [
                    'stock_status' => $status,
                    'available_quantity' => null,
                    'remaining_capacity' => $qty,
                    'monthly_capacity' => null,
                    'available_from' => $from instanceof CarbonInterface ? $from : null,
                ];
            })(),
            OfferingType::WhiteLabeling => (function () use ($rows): array {
                $capRows = $rows->where('kind', InventoryKind::ProductionCapacity);
                $monthly = $capRows->isEmpty() ? null : (int) $capRows->sum('quantity');

                return [
                    'stock_status' => StockStatus::MadeToOrder,
                    'available_quantity' => null,
                    'remaining_capacity' => null,
                    'monthly_capacity' => $monthly,
                    'available_from' => null,
                ];
            })(),
        };
    }

    /** @param list<string> $values */
    private function decimalBoundary(array $values, bool $min): ?string
    {
        if ($values === []) {
            return null;
        }

        $boundary = BigDecimal::of($values[0]);
        foreach ($values as $value) {
            $current = BigDecimal::of($value);
            if (($min && $current->isLessThan($boundary)) || (! $min && $current->isGreaterThan($boundary))) {
                $boundary = $current;
            }
        }

        return (string) $boundary->toScale(2);
    }
}

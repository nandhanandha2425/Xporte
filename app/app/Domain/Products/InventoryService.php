<?php

namespace App\Domain\Products;

use App\Domain\Catalog\CatalogProjector;
use App\Enums\InventoryKind;
use App\Enums\OfferingType;
use App\Models\Product;
use App\Models\ProductInventory;
use App\Models\ProductOfferingControl;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Updates live inventory / capacity and offering pause state instantly without triggering revision review
 * (docs/plan.md §8.2, PR-03), then updates the public catalog copy.
 */
final class InventoryService
{
    public function __construct(private readonly CatalogProjector $catalog) {}

    public static function kindForOffering(OfferingType $type): InventoryKind
    {
        return match ($type) {
            OfferingType::ReadyToShip => InventoryKind::Stock,
            OfferingType::PreOrder => InventoryKind::PreOrderCapacity,
            OfferingType::WhiteLabeling => InventoryKind::ProductionCapacity,
        };
    }

    /** @param array{quantity: int, low_stock_threshold?: ?int, warehouse_label?: ?string, available_from?: ?string} $data */
    public function updateInventory(User $actor, Product $product, OfferingType $type, array $data): ProductInventory
    {
        Gate::forUser($actor)->authorize('update', $product);
        $kind = self::kindForOffering($type);

        return DB::transaction(function () use ($actor, $product, $type, $kind, $data): ProductInventory {
            $product = Product::query()->whereKey($product->id)->lockForUpdate()->firstOrFail();
            $inventory = ProductInventory::query()
                ->where('product_id', $product->id)
                ->where('offering_type', $type)
                ->where('kind', $kind)
                ->whereNull('variant_label')
                ->lockForUpdate()
                ->first();

            if (! $inventory instanceof ProductInventory) {
                $inventory = new ProductInventory([
                    'product_id' => $product->id,
                    'vendor_id' => $product->vendor_id,
                    'offering_type' => $type,
                    'kind' => $kind,
                    'variant_label' => null,
                ]);
            }

            $inventory->fill([
                'quantity' => max(0, (int) $data['quantity']),
                'low_stock_threshold' => isset($data['low_stock_threshold'])
                    ? max(0, (int) $data['low_stock_threshold'])
                    : null,
                'warehouse_label' => array_key_exists('warehouse_label', $data) ? (trim((string) $data['warehouse_label']) ?: null) : $inventory->warehouse_label,
                'available_from' => array_key_exists('available_from', $data) ? ($data['available_from'] ?: null) : $inventory->available_from,
            ]);
            $inventory->lock_version = $inventory->exists ? $inventory->lock_version + 1 : 0;
            $inventory->save();

            activity('inventory')->causedBy($actor)->performedOn($product)
                ->withProperties(['offering_type' => $type->value, 'quantity' => $inventory->quantity])
                ->event('inventory_updated')->log('Updated product inventory');

            $this->catalog->syncProduct($product);

            return $inventory->refresh();
        });
    }

    public function setOfferingPaused(User $actor, Product $product, OfferingType $type, bool $paused, ?string $reason = null): ProductOfferingControl
    {
        Gate::forUser($actor)->authorize('update', $product);

        return DB::transaction(function () use ($actor, $product, $type, $paused, $reason): ProductOfferingControl {
            $product = Product::query()->whereKey($product->id)->lockForUpdate()->firstOrFail();
            $control = ProductOfferingControl::query()
                ->where('product_id', $product->id)
                ->where('offering_type', $type)
                ->lockForUpdate()
                ->first();

            if (! $control instanceof ProductOfferingControl) {
                $control = new ProductOfferingControl([
                    'product_id' => $product->id,
                    'vendor_id' => $product->vendor_id,
                    'offering_type' => $type,
                ]);
            }

            $control->fill([
                'is_paused' => $paused,
                'pause_reason' => $paused ? (trim((string) $reason) ?: null) : null,
                'paused_at' => $paused ? now() : null,
                'paused_by' => $paused ? $actor->id : null,
            ])->save();

            activity('inventory')->causedBy($actor)->performedOn($product)
                ->withProperties(['offering_type' => $type->value, 'paused' => $paused])
                ->event($paused ? 'offering_paused' : 'offering_resumed')
                ->log($paused ? 'Paused offering' : 'Resumed offering');

            $this->catalog->syncProduct($product);

            return $control->refresh();
        });
    }
}

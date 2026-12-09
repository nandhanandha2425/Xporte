<?php

namespace Database\Factories;

use App\Enums\InventoryKind;
use App\Enums\OfferingType;
use App\Models\Product;
use App\Models\ProductInventory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProductInventory>
 */
class ProductInventoryFactory extends Factory
{
    public function definition(): array
    {
        return [
            'product_id' => Product::factory(),
            'vendor_id' => fn (array $attributes) => Product::query()->findOrFail((int) $attributes['product_id'])->vendor_id,
            'offering_type' => OfferingType::ReadyToShip,
            'kind' => InventoryKind::Stock,
            'warehouse_label' => 'Main warehouse',
            'quantity' => 500,
            'low_stock_threshold' => 50,
        ];
    }
}

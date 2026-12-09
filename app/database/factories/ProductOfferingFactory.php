<?php

namespace Database\Factories;

use App\Enums\OfferingType;
use App\Models\ProductOffering;
use App\Models\ProductRevision;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProductOffering>
 */
class ProductOfferingFactory extends Factory
{
    public function definition(): array
    {
        return [
            'revision_id' => ProductRevision::factory(),
            'vendor_id' => fn (array $attributes) => ProductRevision::query()->findOrFail((int) $attributes['revision_id'])->vendor_id,
            'offering_type' => OfferingType::ReadyToShip,
            'vendor_price_min' => '80.00',
            'vendor_price_max' => '150.00',
            'moq' => 100,
            'lead_time_min_days' => 3,
            'lead_time_max_days' => 7,
        ];
    }
}

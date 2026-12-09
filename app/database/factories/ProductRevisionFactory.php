<?php

namespace Database\Factories;

use App\Enums\ModerationStatus;
use App\Enums\RevisionState;
use App\Models\Product;
use App\Models\ProductRevision;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProductRevision>
 */
class ProductRevisionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'product_id' => Product::factory(),
            'vendor_id' => fn (array $attributes) => Product::query()->findOrFail((int) $attributes['product_id'])->vendor_id,
            'number' => fn (array $attributes) => (int) ProductRevision::query()->where('product_id', $attributes['product_id'])->max('number') + 1,
            'state' => RevisionState::Draft,
            'name' => ucfirst(implode(' ', (array) fake()->words(3))),
            'short_description' => fake()->sentence(),
            'description' => '<p>'.fake()->paragraph().'</p>',
            'unit' => 'piece',
            'country_of_origin' => 'IN',
            'hsn_code' => '6109',
            'certifications' => [],
            'tags' => ['cotton'],
            'moderation_status' => ModerationStatus::Clean,
        ];
    }
}

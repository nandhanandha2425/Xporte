<?php

namespace Database\Factories;

use App\Enums\OfferingType;
use App\Enums\ProductStatus;
use App\Enums\RevisionState;
use App\Models\Product;
use App\Models\ProductOffering;
use App\Models\ProductRevision;
use App\Models\Vendor;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    public function definition(): array
    {
        return [
            'vendor_id' => Vendor::factory(),
            'slug' => Str::slug(implode(' ', (array) fake()->unique()->words(3))).'-'.Str::lower(Str::random(5)),
            'status' => ProductStatus::Draft,
        ];
    }

    /** A published product with an approved live revision offering Ready to Ship. */
    public function published(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => ProductStatus::Published,
            'first_published_at' => now()->subDays(3),
            'published_at' => now()->subDays(3),
        ])->afterCreating(function (Product $product) {
            $revision = ProductRevision::factory()->for($product)->create([
                'vendor_id' => $product->vendor_id,
                'state' => RevisionState::Approved,
                'approved_at' => now()->subDays(3),
                'published_at' => now()->subDays(3),
            ]);
            ProductOffering::factory()->for($revision, 'revision')->create([
                'vendor_id' => $product->vendor_id,
                'offering_type' => OfferingType::ReadyToShip,
            ]);
            $product->forceFill(['live_revision_id' => $revision->id])->save();
        });
    }
}

<?php

namespace App\Http\Resources\Api\V1;

use App\Domain\Catalog\PublicProductData;
use App\Enums\OfferingType;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A product in API listings (docs/plan.md §9.4): customer prices only, and only when they are shown publicly. Every
 * field is listed here; PV-03 fails on any other.
 *
 * @property-read PublicProductData $resource
 */
final class ProductSummaryResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return self::fields($this->resource);
    }

    /** @return array<string, mixed> */
    public static function fields(PublicProductData $product): array
    {
        $image = $product->images[0] ?? null;

        return [
            'slug' => $product->slug,
            'name' => $product->name,
            'url' => route('storefront.products.show', ['slug' => $product->slug]),
            'short_description' => $product->shortDescription,
            'image' => $image === null ? null : [
                'url' => url($image['url']),
                'alt' => $image['alt'],
                'width' => $image['width'],
                'height' => $image['height'],
            ],
            'unit' => $product->unit,
            'offering_types' => array_map(fn (OfferingType $type): string => $type->value, $product->offeringTypes),
            'price' => $product->priceMin === null && $product->priceMax === null ? null : [
                'min' => $product->priceMin,
                'max' => $product->priceMax,
                'currency' => 'INR',
                'includes_gst' => false,
            ],
            'min_order_quantity' => $product->minMoq,
            'min_lead_time_days' => $product->minLeadTimeDays,
            'sample_available' => $product->sampleAvailable,
            'customization_available' => $product->customizationAvailable,
            'in_stock' => $product->inStock,
            'is_featured' => $product->isFeatured,
            'supplier' => $product->vendor === null ? null : [
                'slug' => $product->vendor->slug,
                'name' => $product->vendor->name,
                'is_verified' => $product->vendor->isVerified,
                'url' => route('storefront.suppliers.show', ['slug' => $product->vendor->slug]),
            ],
            'category' => $product->category === null ? null : [
                'slug' => $product->category->slug,
                'name' => $product->category->name,
                'url' => route('storefront.categories.show', ['slug' => $product->category->slug]),
            ],
        ];
    }
}

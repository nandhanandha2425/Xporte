<?php

namespace App\Http\Resources\Api\V1;

use App\Domain\Catalog\PublicOfferingData;
use App\Domain\Catalog\PublicProductData;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One product with its full details and each sourcing option's customer terms (docs/plan.md §9.4). Every field is
 * listed here; PV-03 fails on any other.
 *
 * @property-read PublicProductData $resource
 */
final class ProductResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $product = $this->resource;

        return [
            ...ProductSummaryResource::fields($product),
            'description_html' => $product->descriptionHtml,
            'country_of_origin' => $product->countryOfOrigin,
            'packaging_details' => $product->packagingDetails,
            'certifications' => $product->certifications,
            'tags' => $product->tags,
            'specifications' => $product->specifications,
            'variants' => $product->variants,
            'images' => array_map(fn (array $image): array => [
                'url' => url($image['url']),
                'alt' => $image['alt'],
                'width' => $image['width'],
                'height' => $image['height'],
            ], $product->images),
            'youtube_video_id' => $product->youtubeVideoId,
            'published_at' => $product->publishedAt,
            'offerings' => array_map(fn (PublicOfferingData $offering): array => [
                'type' => $offering->type->value,
                'type_label' => $offering->type->getLabel(),
                'price_min' => $offering->priceMin,
                'price_max' => $offering->priceMax,
                'price_tiers' => $offering->priceTiers,
                'moq' => $offering->moq,
                'lead_time_min_days' => $offering->leadTimeMinDays,
                'lead_time_max_days' => $offering->leadTimeMaxDays,
                'sample_available' => $offering->sampleAvailable,
                'sample_price' => $offering->samplePrice,
                'customization_moq' => $offering->customizationMoq,
                'customizations' => $offering->customizations,
                'available_from' => $offering->availableFrom,
                'estimated_delivery_date' => $offering->estimatedDeliveryDate,
                'production_specs' => $offering->productionSpecs,
                'package_quantity' => $offering->packageQuantity,
                'stock_status' => $offering->stockStatus?->value,
                'available_quantity' => $offering->availableQuantity,
                'remaining_capacity' => $offering->remainingCapacity,
                'monthly_capacity' => $offering->monthlyCapacity,
            ], $product->offerings),
        ];
    }
}

<?php

namespace App\Http\Resources\Api\V1;

use App\Domain\Catalog\PublicCategoryData;
use App\Domain\Catalog\PublicVendorData;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A supplier's public profile (docs/plan.md v2.1 #9): no phone numbers, emails, WhatsApp numbers or addresses exist
 * in the source data, and every field returned is listed here; PV-03 fails on any other.
 *
 * @property-read array{supplier: PublicVendorData, categories: list<PublicCategoryData>} $resource
 */
final class SupplierResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $supplier = $this->resource['supplier'];

        return [
            'slug' => $supplier->slug,
            'name' => $supplier->name,
            'url' => route('storefront.suppliers.show', ['slug' => $supplier->slug]),
            'logo_url' => $supplier->logoUrl === null ? null : url($supplier->logoUrl),
            'description' => $supplier->description,
            'youtube_video_id' => $supplier->youtubeVideoId,
            'is_verified' => $supplier->isVerified,
            'business_type' => $supplier->businessType?->value,
            'business_type_label' => $supplier->businessType?->getLabel(),
            'year_established' => $supplier->yearEstablished,
            'years_in_business' => $supplier->yearsInBusiness,
            'product_count' => $supplier->productCount,
            'categories' => array_map(fn (PublicCategoryData $category): array => [
                'slug' => $category->slug,
                'name' => $category->name,
                'url' => route('storefront.categories.show', ['slug' => $category->slug]),
            ], $this->resource['categories']),
        ];
    }
}

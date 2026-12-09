<?php

namespace App\Http\Resources\Api\V1;

use App\Domain\Catalog\PublicCategoryData;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A category in the public API (docs/plan.md §9.4). Every field is listed here; PV-03 fails on any other.
 *
 * @property-read PublicCategoryData $resource
 */
final class CategoryResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'slug' => $this->resource->slug,
            'name' => $this->resource->name,
            'description' => $this->resource->description,
            'url' => route('storefront.categories.show', ['slug' => $this->resource->slug]),
            'children' => array_map(fn (PublicCategoryData $child): array => [
                'slug' => $child->slug,
                'name' => $child->name,
                'description' => $child->description,
                'url' => route('storefront.categories.show', ['slug' => $child->slug]),
            ], $this->resource->children),
        ];
    }
}

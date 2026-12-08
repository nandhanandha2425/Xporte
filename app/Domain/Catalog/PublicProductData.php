<?php

namespace App\Domain\Catalog;

use App\Enums\OfferingType;
use App\Models\Catalog\CatalogProduct;
use App\Models\Catalog\CatalogProductOffering;
use Illuminate\Support\Str;

/**
 * A published product as customers see it (docs/plan.md §5 level 3), with customer prices only. The supplier,
 * category and offerings are included when they were loaded with the product. Nested JSON lists are re-built key by
 * key; these shapes are the contract CatalogProjector (Phase 3) writes to.
 */
final readonly class PublicProductData
{
    /**
     * @param  list<string>  $certifications
     * @param  list<string>  $tags
     * @param  list<array{label: string, value: string}>  $specifications
     * @param  list<array{label: string, options: list<string>}>  $variants
     * @param  list<array{url: string, alt: string, width: ?int, height: ?int, placeholder: ?string}>  $images
     * @param  list<OfferingType>  $offeringTypes
     * @param  list<PublicOfferingData>  $offerings
     */
    public function __construct(
        public string $slug,
        public string $name,
        public ?string $shortDescription,
        public ?string $descriptionHtml,
        public string $unit,
        public string $countryOfOrigin,
        public ?string $packagingDetails,
        public array $certifications,
        public array $tags,
        public array $specifications,
        public array $variants,
        public array $images,
        public ?string $youtubeVideoId,
        public array $offeringTypes,
        public ?string $priceMin,
        public ?string $priceMax,
        public ?int $minMoq,
        public ?int $minLeadTimeDays,
        public bool $sampleAvailable,
        public bool $customizationAvailable,
        public bool $isFeatured,
        public bool $isVerifiedSupplier,
        public bool $inStock,
        public ?string $publishedAt,
        public ?PublicVendorData $vendor = null,
        public ?PublicCategoryData $category = null,
        public array $offerings = [],
    ) {}

    public static function fromModel(CatalogProduct $product, bool $showPrices): self
    {
        $strings = fn (mixed $list): array => array_values(array_map('strval', array_filter((array) $list, 'is_scalar')));

        $specifications = [];
        foreach ((array) $product->specifications as $row) {
            if (is_array($row) && isset($row['label'], $row['value'])) {
                $specifications[] = ['label' => (string) $row['label'], 'value' => (string) $row['value']];
            }
        }

        $variants = [];
        foreach ((array) $product->variants as $row) {
            if (is_array($row) && isset($row['label'])) {
                $variants[] = ['label' => (string) $row['label'], 'options' => $strings($row['options'] ?? [])];
            }
        }

        $images = [];
        foreach ((array) $product->images as $row) {
            if (is_array($row) && isset($row['url'])) {
                $images[] = [
                    'url' => (string) $row['url'],
                    'alt' => (string) ($row['alt'] ?? $product->name),
                    'width' => isset($row['width']) ? (int) $row['width'] : null,
                    'height' => isset($row['height']) ? (int) $row['height'] : null,
                    'placeholder' => isset($row['placeholder']) ? (string) $row['placeholder'] : null,
                ];
            }
        }

        $offeringTypes = array_values(array_filter(array_map(
            fn (mixed $type) => is_string($type) ? OfferingType::tryFrom($type) : null,
            (array) $product->offering_types,
        )));

        return new self(
            slug: $product->slug,
            name: $product->name,
            shortDescription: $product->short_description,
            descriptionHtml: $product->description_html !== null ? Str::sanitizeHtml($product->description_html) : null,
            unit: $product->unit,
            countryOfOrigin: $product->country_of_origin,
            packagingDetails: $product->packaging_details,
            certifications: $strings($product->certifications),
            tags: $strings($product->tags),
            specifications: $specifications,
            variants: $variants,
            images: $images,
            youtubeVideoId: $product->youtube_video_id,
            offeringTypes: $offeringTypes,
            priceMin: $showPrices ? $product->price_min : null,
            priceMax: $showPrices ? $product->price_max : null,
            minMoq: $product->min_moq,
            minLeadTimeDays: $product->min_lead_time_days,
            sampleAvailable: (bool) $product->sample_available,
            customizationAvailable: (bool) $product->customization_available,
            isFeatured: (bool) $product->is_featured,
            isVerifiedSupplier: (bool) $product->is_verified_supplier,
            inStock: (bool) $product->in_stock,
            publishedAt: $product->published_at?->toIso8601String(),
            vendor: $product->relationLoaded('vendor') && $product->vendor !== null ? PublicVendorData::fromModel($product->vendor) : null,
            category: $product->relationLoaded('category') && $product->category !== null ? PublicCategoryData::fromModel($product->category) : null,
            offerings: $product->relationLoaded('offerings')
                ? array_values($product->offerings->map(fn (CatalogProductOffering $offering) => PublicOfferingData::fromModel($offering, $showPrices))->all())
                : [],
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'slug' => $this->slug,
            'name' => $this->name,
            'short_description' => $this->shortDescription,
            'description_html' => $this->descriptionHtml,
            'unit' => $this->unit,
            'country_of_origin' => $this->countryOfOrigin,
            'packaging_details' => $this->packagingDetails,
            'certifications' => $this->certifications,
            'tags' => $this->tags,
            'specifications' => $this->specifications,
            'variants' => $this->variants,
            'images' => $this->images,
            'youtube_video_id' => $this->youtubeVideoId,
            'offering_types' => array_map(fn (OfferingType $type) => $type->value, $this->offeringTypes),
            'price_min' => $this->priceMin,
            'price_max' => $this->priceMax,
            'min_moq' => $this->minMoq,
            'min_lead_time_days' => $this->minLeadTimeDays,
            'sample_available' => $this->sampleAvailable,
            'customization_available' => $this->customizationAvailable,
            'is_featured' => $this->isFeatured,
            'is_verified_supplier' => $this->isVerifiedSupplier,
            'in_stock' => $this->inStock,
            'published_at' => $this->publishedAt,
            'vendor' => $this->vendor?->toArray(),
            'category' => $this->category?->toArray(),
            'offerings' => array_map(fn (PublicOfferingData $offering) => $offering->toArray(), $this->offerings),
        ];
    }
}

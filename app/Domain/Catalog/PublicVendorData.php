<?php

namespace App\Domain\Catalog;

use App\Enums\BusinessType;
use App\Models\Catalog\CatalogVendor;

/**
 * A supplier as customers see it (docs/plan.md §5, v2.1 #9): name, logo, description, approved video, verified badge,
 * business type and years in business. There is no field for contact numbers, emails, WhatsApp or addresses, and
 * the internal vendor id is not exposed.
 */
final readonly class PublicVendorData
{
    /** @param list<string> $showroomImages */
    public function __construct(
        public string $slug,
        public string $name,
        public ?string $logoUrl,
        public ?string $logoPlaceholder,
        public ?string $description,
        public ?string $youtubeVideoId,
        public ?string $videoUrl,
        public bool $isVerified,
        public ?BusinessType $businessType,
        public ?int $yearEstablished,
        public ?int $yearsInBusiness,
        public int $productCount,
        public ?string $countryCode = null,
        public array $showroomImages = [],
    ) {}

    public static function fromModel(CatalogVendor $vendor): self
    {
        $established = $vendor->year_established;

        return new self(
            slug: $vendor->slug,
            name: $vendor->display_name,
            logoUrl: $vendor->logo_url,
            logoPlaceholder: $vendor->logo_placeholder,
            description: $vendor->description,
            youtubeVideoId: $vendor->youtube_video_id,
            videoUrl: $vendor->video_url,
            isVerified: (bool) $vendor->is_verified,
            businessType: BusinessType::tryFrom((string) $vendor->business_type),
            yearEstablished: $established,
            yearsInBusiness: $established === null ? null : max(0, now()->year - $established),
            productCount: (int) $vendor->product_count,
            countryCode: $vendor->country_code,
            showroomImages: $vendor->showroom_images ?? [],
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'slug' => $this->slug,
            'name' => $this->name,
            'logo_url' => $this->logoUrl,
            'logo_placeholder' => $this->logoPlaceholder,
            'description' => $this->description,
            'youtube_video_id' => $this->youtubeVideoId,
            'is_verified' => $this->isVerified,
            'business_type' => $this->businessType?->value,
            'business_type_label' => $this->businessType?->getLabel(),
            'year_established' => $this->yearEstablished,
            'years_in_business' => $this->yearsInBusiness,
            'product_count' => $this->productCount,
        ];
    }
}

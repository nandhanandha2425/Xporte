<?php

namespace App\Domain\Catalog;

use App\Domain\Security\SecureFiles;
use App\Enums\ModerationStatus;
use App\Enums\OfferingType;
use App\Models\Category;
use App\Models\Media;
use App\Models\Product;
use App\Models\ProductInventory;
use App\Models\ProductOfferingControl;
use App\Models\ProductRevision;
use App\Models\User;
use App\Models\Vendor;
use App\Models\YoutubeVideo;
use App\Support\Database\DatabaseContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Projects any ProductRevision into the customer-safe PublicProductData DTO for staff/vendor preview
 * (/preview/products/{revision}, docs/plan.md §8.2, PR-04), serving files exclusively via SecureFiles::temporaryUrl().
 */
final class PreviewProductBuilder
{
    public function __construct(
        private readonly OfferingProjector $offerings,
        private readonly SecureFiles $secureFiles,
        private readonly DatabaseContext $context,
    ) {}

    public function build(ProductRevision $revision, User $viewer): PublicProductData
    {
        $revision->loadMissing([
            'product',
            'vendor.media',
            'category',
            'subcategory',
            'specifications',
            'variants',
            'mediaLinks.media',
            'offerings.priceTiers',
            'offerings.customizations',
        ]);

        /** @var Product $product */
        $product = $revision->product;
        /** @var Vendor $vendor */
        $vendor = $revision->vendor;

        $controls = ProductOfferingControl::query()
            ->where('product_id', $product->id)
            ->get()
            ->keyBy(fn (ProductOfferingControl $control): string => $control->offering_type->value);

        /** @var Collection<string, Collection<int, ProductInventory>> $inventoryByType */
        $inventoryByType = ProductInventory::query()
            ->where('product_id', $product->id)
            ->get()
            ->groupBy(fn (ProductInventory $row): string => $row->offering_type->value);

        $projected = $this->context->asSystem(fn () => $this->offerings->project($product, $vendor, $revision, $controls, $inventoryByType));

        $images = [];
        $links = $revision->mediaLinks
            ->where('collection', 'images')
            ->sortBy([['is_primary', 'desc'], ['sort_order', 'asc'], ['id', 'asc']]);

        foreach ($links as $link) {
            $media = $link->media;
            if (! $media instanceof Media || ! $this->isPreviewableImage($media)) {
                continue;
            }

            $images[] = [
                'url' => $this->secureFiles->temporaryUrl($media, $viewer),
                'alt' => $link->alt_text ?: $revision->name,
                'width' => null,
                'height' => null,
                'placeholder' => null,
            ];
        }

        $specs = $revision->specifications->sortBy(['sort_order', 'id'])->map(fn ($spec): array => [
            'label' => $spec->name,
            'value' => $spec->value,
        ])->values()->all();

        $variants = $revision->variants->sortBy(['sort_order', 'id'])->map(fn ($variant): array => [
            'label' => $variant->attribute,
            'options' => array_values(array_map('strval', (array) $variant->values)),
        ])->values()->all();

        return new PublicProductData(
            slug: $product->slug,
            name: $revision->name,
            shortDescription: $revision->short_description,
            descriptionHtml: $revision->description !== null ? Str::sanitizeHtml($revision->description) : null,
            unit: $revision->unit,
            countryOfOrigin: $revision->country_of_origin,
            packagingDetails: $revision->packaging_details,
            certifications: array_values(array_map('strval', (array) $revision->certifications)),
            tags: array_values(array_map('strval', (array) $revision->tags)),
            specifications: array_values($specs),
            variants: array_values($variants),
            images: $images,
            youtubeVideoId: $this->previewYoutubeId($revision->youtube_video_id),
            offeringTypes: array_map(OfferingType::from(...), $projected['offering_types']),
            priceMin: $projected['price_min'],
            priceMax: $projected['price_max'],
            minMoq: $projected['min_moq'],
            minLeadTimeDays: $projected['min_lead_time_days'],
            sampleAvailable: $projected['sample_available'],
            customizationAvailable: $projected['customization_available'],
            isFeatured: $product->is_featured,
            isVerifiedSupplier: $vendor->isVerified(),
            inStock: $projected['in_stock'],
            publishedAt: $product->published_at?->toIso8601String(),
            vendor: $this->buildVendor($vendor, $viewer),
            category: $revision->category instanceof Category ? $this->buildCategory($revision->category) : null,
            offerings: $projected['dtos'],
        );
    }

    private function buildVendor(Vendor $vendor, User $viewer): PublicVendorData
    {
        $logo = $vendor->media
            ->where('collection_name', 'logo')
            ->sortByDesc('id')
            ->first();

        $logoUrl = ($logo instanceof Media && $this->isPreviewableImage($logo))
            ? $this->secureFiles->temporaryUrl($logo, $viewer)
            : null;

        $productCount = (int) (DB::table('catalog_vendors')
            ->where('vendor_id', $vendor->id)
            ->value('product_count') ?? 0);

        return new PublicVendorData(
            slug: $vendor->slug,
            name: $vendor->company_name,
            logoUrl: $logoUrl,
            logoPlaceholder: null,
            description: $vendor->description,
            youtubeVideoId: $this->previewYoutubeId($vendor->youtube_video_id),
            // Previews render the live data, which has no projected video file yet.
            videoUrl: null,
            isVerified: $vendor->isVerified(),
            businessType: $vendor->business_type,
            yearEstablished: $vendor->year_established,
            yearsInBusiness: $vendor->year_established !== null ? max(0, now()->year - $vendor->year_established) : null,
            productCount: $productCount,
        );
    }

    private function buildCategory(Category $category): PublicCategoryData
    {
        return new PublicCategoryData(
            slug: $category->slug,
            name: $category->name,
            description: $category->description,
            icon: $category->icon,
            isFeatured: $category->is_featured,
            seoTitle: $category->seo_title,
            seoDescription: $category->seo_description,
        );
    }

    private function isPreviewableImage(Media $media): bool
    {
        return $media->getCustomProperty('retired', false) !== true
            && $media->disk === 'local'
            && in_array($media->moderation_status, [ModerationStatus::Clean, ModerationStatus::Cleared], true)
            && in_array($media->mime_type, ['image/jpeg', 'image/png', 'image/webp'], true);
    }

    private function previewYoutubeId(?string $videoId): ?string
    {
        if ($videoId === null) {
            return null;
        }

        return $this->context->asSystem(function () use ($videoId): ?string {
            $video = YoutubeVideo::query()->where('video_id', $videoId)->first();

            return $video?->isVisible() === true ? $videoId : null;
        });
    }
}

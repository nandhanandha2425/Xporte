<?php

namespace App\Domain\Catalog;

use App\Domain\Products\RenditionPublisher;
use App\Enums\ProductStatus;
use App\Enums\VendorStatus;
use App\Models\Product;
use App\Models\ProductInventory;
use App\Models\ProductOfferingControl;
use App\Models\ProductRevision;
use App\Models\Vendor;
use App\Models\YoutubeVideo;
use App\Support\Database\DatabaseContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Keeps the public catalog tables (`catalog_vendors`, `catalog_products`, `catalog_product_offerings`) in step
 * with approved suppliers, published live revisions, live inventory, offering controls and markup rules
 * (docs/plan.md §4, §5 level 1, PC-04).
 */
final class CatalogProjector
{
    public function __construct(
        private readonly DatabaseContext $context,
        private readonly OfferingProjector $offerings,
        private readonly RenditionPublisher $renditions,
    ) {}

    public function syncVendor(Vendor $vendor): void
    {
        $this->context->asSystem(function () use ($vendor): void {
            DB::transaction(function () use ($vendor): void {
                $vendor = Vendor::query()->whereKey($vendor->id)->lockForUpdate()->first();
                if (! $vendor instanceof Vendor || $vendor->status !== VendorStatus::Approved) {
                    if ($vendor instanceof Vendor) {
                        DB::table('catalog_vendors')->where('vendor_id', $vendor->id)->delete();
                    }

                    return;
                }

                $this->upsertVendor($vendor);
            });
        });
    }

    public function syncProduct(Product $product): void
    {
        $this->context->asSystem(function () use ($product): void {
            DB::transaction(function () use ($product): void {
                $product = Product::query()->withTrashed()->whereKey($product->id)->lockForUpdate()->first();
                if (! $product instanceof Product) {
                    return;
                }

                $vendor = Vendor::query()->whereKey($product->vendor_id)->lockForUpdate()->first();
                $revision = $product->live_revision_id !== null
                    ? ProductRevision::query()
                        ->with(['specifications', 'variants', 'offerings.priceTiers', 'offerings.customizations'])
                        ->whereKey($product->live_revision_id)
                        ->first()
                    : null;

                if (! $vendor instanceof Vendor || $vendor->status !== VendorStatus::Approved) {
                    if ($vendor instanceof Vendor) {
                        DB::table('catalog_vendors')->where('vendor_id', $vendor->id)->delete();
                    }

                    return;
                }

                if ($product->trashed() || $product->status !== ProductStatus::Published || ! $revision instanceof ProductRevision) {
                    DB::table('catalog_products')->where('product_id', $product->id)->delete();
                    $this->upsertVendor($vendor);

                    return;
                }

                $this->upsertVendor($vendor);
                $this->upsertProduct($product, $vendor, $revision);
                $this->refreshVendorCounts($vendor->id);
            });
        });
    }

    /** @return array{vendors: int, products: int} */
    public function rebuildAll(): array
    {
        return $this->context->asSystem(function (): array {
            // Each record is rechecked under the same lock used by live updates.
            Vendor::query()->select('id')->eachById(fn (Vendor $vendor) => $this->syncVendor($vendor));
            Product::query()->withTrashed()->select('id')->eachById(fn (Product $product) => $this->syncProduct($product));

            return ['vendors' => DB::table('catalog_vendors')->count(), 'products' => DB::table('catalog_products')->count()];
        });
    }

    private function upsertVendor(Vendor $vendor): void
    {
        $logo = $this->renditions->publishVendorLogo($vendor);
        $videoId = $this->visibleYoutubeId($vendor->youtube_video_id);
        $videoUrl = $this->renditions->publishVendorVideo($vendor);
        $categoryIds = $vendor->categories()->orderBy('categories.id')->pluck('categories.id')->map(fn ($id): int => (int) $id)->values()->all();
        $productCount = Product::query()->where('vendor_id', $vendor->id)->where('status', ProductStatus::Published)->whereNotNull('live_revision_id')->count();

        $payload = [
            'vendor_id' => $vendor->id,
            'slug' => $vendor->slug,
            'display_name' => $vendor->company_name,
            'logo_url' => $logo['url'],
            'logo_placeholder' => $logo['placeholder'],
            'description' => $vendor->description,
            'youtube_video_id' => $videoId,
            'video_url' => $videoUrl,
            'is_verified' => $vendor->isVerified(),
            'business_type' => $vendor->business_type?->value,
            'year_established' => $vendor->year_established,
            'country_code' => $vendor->country_code,
            'category_ids' => json_encode($categoryIds, JSON_THROW_ON_ERROR),
            'showroom_images' => json_encode($this->renditions->publishShowroomPhotos($vendor), JSON_THROW_ON_ERROR),
            'product_count' => $productCount,
            'published_at' => $vendor->approved_at ?? now(),
            'updated_at' => now(),
        ];

        DB::table('catalog_vendors')->upsert([$payload], ['vendor_id'], array_keys(collect($payload)->except('vendor_id')->all()));
        DB::table('catalog_products')->where('vendor_id', $vendor->id)->update([
            'is_verified_supplier' => $vendor->isVerified(),
            'updated_at' => now(),
        ]);
    }

    private function upsertProduct(Product $product, Vendor $vendor, ProductRevision $revision): void
    {
        $controls = ProductOfferingControl::query()
            ->where('product_id', $product->id)
            ->get()
            ->keyBy(fn (ProductOfferingControl $control): string => $control->offering_type->value);

        /** @var Collection<string, Collection<int, ProductInventory>> $inventoryByType */
        $inventoryByType = ProductInventory::query()
            ->where('product_id', $product->id)
            ->get()
            ->groupBy(fn (ProductInventory $row): string => $row->offering_type->value);

        $projected = $this->offerings->project($product, $vendor, $revision, $controls, $inventoryByType);

        $images = $this->renditions->publishRevisionImages($product, $revision);
        $specs = $revision->specifications->sortBy(['sort_order', 'id'])->map(fn ($spec): array => [
            'label' => $spec->name,
            'value' => $spec->value,
            'group' => $spec->group,
        ])->values()->all();
        $variants = $revision->variants->sortBy(['sort_order', 'id'])->map(fn ($variant): array => [
            'label' => $variant->attribute,
            'options' => array_values(array_map('strval', (array) $variant->values)),
        ])->values()->all();

        $productPayload = [
            'product_id' => $product->id,
            'vendor_id' => $vendor->id,
            'slug' => $product->slug,
            'name' => $revision->name,
            'short_description' => $revision->short_description,
            'description_html' => $revision->description !== null ? Str::sanitizeHtml($revision->description) : null,
            'category_id' => $revision->category_id,
            'subcategory_id' => $revision->subcategory_id,
            'unit' => $revision->unit,
            'country_of_origin' => $revision->country_of_origin,
            'packaging_details' => $revision->packaging_details,
            'certifications' => json_encode(array_values((array) $revision->certifications), JSON_THROW_ON_ERROR),
            'tags' => json_encode(array_values((array) $revision->tags), JSON_THROW_ON_ERROR),
            'specifications' => json_encode($specs, JSON_THROW_ON_ERROR),
            'variants' => json_encode($variants, JSON_THROW_ON_ERROR),
            'attributes' => json_encode((object) FilterAttributes::extract($specs, $variants), JSON_THROW_ON_ERROR),
            'images' => json_encode($images, JSON_THROW_ON_ERROR),
            'youtube_video_id' => $this->visibleYoutubeId($revision->youtube_video_id),
            'offering_types' => json_encode($projected['offering_types'], JSON_THROW_ON_ERROR),
            'price_min' => $projected['price_min'],
            'price_max' => $projected['price_max'],
            'min_moq' => $projected['min_moq'],
            'min_lead_time_days' => $projected['min_lead_time_days'],
            'sample_available' => $projected['sample_available'],
            'customization_available' => $projected['customization_available'],
            'is_featured' => $product->is_featured,
            'is_verified_supplier' => $vendor->isVerified(),
            'in_stock' => $projected['in_stock'],
            'published_at' => $product->published_at ?? now(),
            'updated_at' => now(),
        ];

        DB::table('catalog_products')->upsert([$productPayload], ['product_id'], array_keys(collect($productPayload)->except('product_id')->all()));
        DB::table('catalog_product_offerings')->where('product_id', $product->id)->delete();
        if ($projected['rows'] !== []) {
            DB::table('catalog_product_offerings')->insert($projected['rows']);
        }
    }

    private function refreshVendorCounts(int $vendorId): void
    {
        $count = DB::table('catalog_products')->where('vendor_id', $vendorId)->count();
        DB::table('catalog_vendors')->where('vendor_id', $vendorId)->update([
            'product_count' => $count,
            'updated_at' => now(),
        ]);
    }

    private function visibleYoutubeId(?string $videoId): ?string
    {
        if ($videoId === null) {
            return null;
        }
        $video = YoutubeVideo::query()->where('video_id', $videoId)->first();

        return $video instanceof YoutubeVideo && $video->isVisible() ? $videoId : null;
    }
}

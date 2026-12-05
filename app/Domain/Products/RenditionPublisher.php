<?php

namespace App\Domain\Products;

use App\Domain\Moderation\ApprovedImagePublisher;
use App\Enums\ModerationStatus;
use App\Models\Media;
use App\Models\Product;
use App\Models\ProductRevision;
use App\Models\Vendor;
use Illuminate\Support\Facades\Storage;

/**
 * Publishes approved product and supplier images to public WebP renditions with blurred placeholders
 * (docs/plan.md §3, §8.2, §9.3). Unclean, flagged, pending or rejected files are never published (MD-06).
 */
final class RenditionPublisher
{
    public function __construct(private readonly ApprovedImagePublisher $publisher) {}

    /** @return list<array{url: string, alt: string, width: ?int, height: ?int, placeholder: ?string}> */
    public function publishRevisionImages(Product $product, ProductRevision $revision): array
    {
        $links = $revision->mediaLinks()
            ->where('collection', 'images')
            ->with('media')
            ->orderByDesc('is_primary')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $images = [];
        foreach ($links as $link) {
            $media = $link->media;
            if (! $media instanceof Media || ! $this->isPublishableImage($media)) {
                continue;
            }

            $relative = $this->publisher->publish($media, 'products/'.$product->id);
            [$width, $height] = $this->dimensions($relative);

            $images[] = [
                'url' => '/storage/'.$relative,
                'alt' => $link->alt_text ?: $revision->name,
                'width' => $width,
                'height' => $height,
                'placeholder' => $this->placeholder($relative),
            ];
        }

        return $images;
    }

    /** @return array{url: ?string, placeholder: ?string} */
    public function publishVendorLogo(Vendor $vendor): array
    {
        $logo = $vendor->media()
            ->where('collection_name', 'logo')
            ->latest('id')
            ->first();

        if (! $logo instanceof Media || ! $this->isPublishableImage($logo)) {
            return ['url' => null, 'placeholder' => null];
        }

        $relative = $this->publisher->publish($logo, 'vendors/'.$vendor->id);

        return [
            'url' => '/storage/'.$relative,
            'placeholder' => $this->placeholder($relative),
        ];
    }

    public function isPublishableImage(Media $media): bool
    {
        return $media->disk === 'local'
            && $media->getCustomProperty('retired', false) !== true
            && in_array($media->moderation_status, [ModerationStatus::Clean, ModerationStatus::Cleared], true)
            && in_array($media->mime_type, ['image/jpeg', 'image/png', 'image/webp'], true);
    }

    /** @return array{0: ?int, 1: ?int} */
    private function dimensions(string $relativePath): array
    {
        $absolute = Storage::disk('public')->path($relativePath);
        if (! is_file($absolute)) {
            return [null, null];
        }
        $info = @getimagesize($absolute);

        return is_array($info) ? [(int) $info[0], (int) $info[1]] : [null, null];
    }

    private function placeholder(string $relativePath): ?string
    {
        $absolute = Storage::disk('public')->path($relativePath);
        $bytes = is_file($absolute) ? file_get_contents($absolute) : false;
        $source = $bytes === false ? false : @imagecreatefromstring($bytes);
        if ($source === false) {
            return null;
        }

        $width = max(1, imagesx($source));
        $height = max(1, imagesy($source));
        $factor = 16 / max($width, $height);
        $targetWidth = max(1, (int) round($width * $factor));
        $targetHeight = max(1, (int) round($height * $factor));
        $thumb = imagecreatetruecolor($targetWidth, $targetHeight);
        if ($thumb === false) {
            return null;
        }

        imagecopyresampled($thumb, $source, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height);
        imagefilter($thumb, IMG_FILTER_GAUSSIAN_BLUR);

        ob_start();
        imagewebp($thumb, null, 30);
        $encoded = ob_get_clean();

        return is_string($encoded) && $encoded !== '' ? 'data:image/webp;base64,'.base64_encode($encoded) : null;
    }
}

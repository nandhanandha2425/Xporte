<?php

namespace App\Models;

use App\Enums\ModerationStatus;
use App\Models\Concerns\GuardsHiddenRowWrites;
use Spatie\MediaLibrary\MediaCollections\Models\Media as BaseMedia;

/**
 * A stored file (Spatie Media Library). Files live on private disks and reach browsers only through SecureFiles
 * (docs/plan.md §5 level 2). vendor_id or customer_id records the owner for row-level security; files with neither,
 * such as offer PDFs, are visible to staff only.
 *
 * @property ModerationStatus $moderation_status
 */
class Media extends BaseMedia
{
    use GuardsHiddenRowWrites;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [...parent::casts(), 'moderation_status' => ModerationStatus::class];
    }

    protected static function booted(): void
    {
        static::creating(function (Media $media): void {
            $owner = $media->model;

            if ($owner instanceof Vendor) {
                $media->vendor_id ??= $owner->getKey();
            } elseif ($owner instanceof Quotation) {
                $media->customer_id ??= $owner->customer_id;
            } elseif ($owner instanceof User && $owner->isCustomer()) {
                $media->customer_id ??= $owner->getKey();
            } elseif ($owner !== null && array_key_exists('vendor_id', $owner->getAttributes())) {
                $media->vendor_id ??= $owner->getAttribute('vendor_id');
            }
        });
    }
}

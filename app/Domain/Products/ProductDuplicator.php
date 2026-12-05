<?php

namespace App\Domain\Products;

use App\Enums\ModerationStatus;
use App\Enums\ProductStatus;
use App\Enums\RevisionState;
use App\Models\Media;
use App\Models\Product;
use App\Models\ProductRevision;
use App\Models\User;
use App\Support\Database\DatabaseContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Duplicates a product from its live or working revision into a fresh draft product (docs/plan.md §8.2, PR-05).
 * Copies content, specifications, variants, offerings, price tiers, customizations and media files; never copies inventory.
 */
final class ProductDuplicator
{
    public function __construct(
        private readonly DatabaseContext $context,
        private readonly ContentFingerprint $fingerprint,
    ) {}

    public function duplicate(User $actor, Product $source): Product
    {
        Gate::forUser($actor)->authorize('duplicate', $source);

        return $this->context->asSystem(fn () => DB::transaction(function () use ($actor, $source): Product {
            $source = Product::query()->whereKey($source->id)->lockForUpdate()->firstOrFail();
            $sourceRevision = $source->liveRevision ?? $source->workingRevision ?? $source->revisions()->orderByDesc('number')->firstOrFail();
            $sourceRevision->load(['specifications', 'variants', 'mediaLinks.media', 'offerings.priceTiers', 'offerings.customizations']);

            $baseName = trim($sourceRevision->name.' (Copy)');
            $copy = Product::query()->create([
                'vendor_id' => $source->vendor_id,
                'slug' => Str::slug(Str::limit($sourceRevision->name, 100, '')).'-'.Str::lower(Str::random(8)),
                'duplicated_from_id' => $source->id,
            ]);
            $copy->forceFill(['status' => ProductStatus::Draft])->save();

            $revision = new ProductRevision([
                ...$sourceRevision->only(ProductRevision::CONTENT_FIELDS),
                'product_id' => $copy->id,
                'vendor_id' => $source->vendor_id,
                'number' => 1,
                'name' => Str::limit($baseName, 200, ''),
            ]);
            $revision->forceFill([
                'state' => RevisionState::Draft,
                'moderation_status' => ModerationStatus::Pending,
            ])->save();

            foreach ($sourceRevision->specifications as $spec) {
                $revision->specifications()->create([
                    'vendor_id' => $source->vendor_id,
                    'group' => $spec->group,
                    'name' => $spec->name,
                    'value' => $spec->value,
                    'sort_order' => $spec->sort_order,
                ]);
            }

            foreach ($sourceRevision->variants as $variant) {
                $revision->variants()->create([
                    'vendor_id' => $source->vendor_id,
                    'attribute' => $variant->attribute,
                    'values' => $variant->values,
                    'sort_order' => $variant->sort_order,
                ]);
            }

            foreach ($sourceRevision->offerings as $offering) {
                $copiedOffering = $revision->offerings()->create([
                    'vendor_id' => $source->vendor_id,
                    'offering_type' => $offering->offering_type,
                    'vendor_price_min' => $offering->vendor_price_min,
                    'vendor_price_max' => $offering->vendor_price_max,
                    'moq' => $offering->moq,
                    'lead_time_min_days' => $offering->lead_time_min_days,
                    'lead_time_max_days' => $offering->lead_time_max_days,
                    'sample_available' => $offering->sample_available,
                    'sample_vendor_price' => $offering->sample_vendor_price,
                    'customization_moq' => $offering->customization_moq,
                    'available_from' => $offering->available_from,
                    'estimated_delivery_date' => $offering->estimated_delivery_date,
                    'production_specs' => $offering->production_specs,
                    'package_quantity' => $offering->package_quantity,
                    'notes' => $offering->notes,
                ]);

                foreach ($offering->priceTiers as $tier) {
                    $copiedOffering->priceTiers()->create([
                        'vendor_id' => $source->vendor_id,
                        'min_qty' => $tier->min_qty,
                        'max_qty' => $tier->max_qty,
                        'vendor_unit_price' => $tier->vendor_unit_price,
                    ]);
                }

                foreach ($offering->customizations as $custom) {
                    $copiedOffering->customizations()->create([
                        'vendor_id' => $source->vendor_id,
                        'kind' => $custom->kind,
                        'description' => $custom->description,
                        'vendor_extra_charge' => $custom->vendor_extra_charge,
                        'charge_basis' => $custom->charge_basis,
                        'min_qty' => $custom->min_qty,
                        'sort_order' => $custom->sort_order,
                    ]);
                }
            }

            foreach ($sourceRevision->mediaLinks as $link) {
                $media = $link->media;
                if (! $media instanceof Media || $media->getCustomProperty('retired', false) === true
                    || $media->moderation_status === ModerationStatus::Rejected) {
                    continue;
                }
                if ($media->disk !== 'local' || $media->moderation_status === ModerationStatus::Pending) {
                    throw ValidationException::withMessages(['product' => 'Wait for the attached files to finish checking before duplicating.']);
                }
                $relative = $media->getPathRelativeToRoot();
                if (! Storage::disk($media->disk)->fileExists($relative)) {
                    continue;
                }

                $ext = pathinfo($media->file_name, PATHINFO_EXTENSION) ?: 'bin';
                /** @var Media $copiedMedia */
                $copiedMedia = $copy->addMediaFromDisk($relative, $media->disk)
                    ->preservingOriginal()
                    ->usingName($media->name)
                    ->usingFileName(Str::uuid().'.'.$ext)
                    ->toMediaCollection($media->collection_name, $media->disk);
                $copiedMedia->forceFill(['moderation_status' => $media->moderation_status])->save();

                $revision->mediaLinks()->create([
                    'vendor_id' => $source->vendor_id,
                    'media_id' => $copiedMedia->id,
                    'collection' => $link->collection,
                    'sort_order' => $link->sort_order,
                    'is_primary' => $link->is_primary,
                    'alt_text' => $link->alt_text,
                ]);
            }

            $revision->forceFill(['content_hash' => $this->fingerprint->compute($revision->refresh())])->save();
            $copy->forceFill(['working_revision_id' => $revision->id])->save();

            activity('product')->causedBy($actor)->performedOn($copy)
                ->withProperties(['duplicated_from' => $source->id])
                ->event('duplicated')->log('Duplicated product');

            return $copy->refresh()->load('workingRevision');
        }));
    }
}

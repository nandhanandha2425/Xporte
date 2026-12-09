<?php

namespace App\Domain\Products;

use App\Domain\Catalog\CatalogProjector;
use App\Domain\Moderation\ContactInfoDetector;
use App\Domain\Moderation\Scanners\YouTube;
use App\Enums\InventoryKind;
use App\Enums\ModerationStatus;
use App\Enums\OfferingType;
use App\Enums\ProductStatus;
use App\Enums\RevisionState;
use App\Enums\ScanStatus;
use App\Enums\VendorStatus;
use App\Jobs\RefreshYoutubeVideo;
use App\Models\Media;
use App\Models\ModerationScan;
use App\Models\Product;
use App\Models\ProductInventory;
use App\Models\ProductRevision;
use App\Models\User;
use App\Models\Vendor;
use App\Models\YoutubeVideo;
use App\Support\Database\DatabaseContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Manages the full product revision lifecycle (docs/plan.md §8.2, PR-01–07, MD-06):
 * draft creation, editing a live product in a separate working revision, submission with no-change detection
 * and text/media moderation, withdrawal, atomic approval & live swap, rejection, and publishing/deactivation.
 */
final class RevisionService
{
    public function __construct(
        private readonly DatabaseContext $context,
        private readonly ContentFingerprint $fingerprint,
        private readonly ContactInfoDetector $detector,
        private readonly CatalogProjector $catalog,
        private readonly YouTube $youtube,
    ) {}

    /** @param array<string, mixed> $data */
    public function createProduct(User $actor, Vendor $vendor, array $data): Product
    {
        Gate::forUser($actor)->authorize('create', Product::class);
        if ($actor->isVendor()) {
            abort_unless($actor->vendor_id === $vendor->id && $vendor->status === VendorStatus::Approved, 403);
        } elseif ($vendor->status !== VendorStatus::Approved) {
            throw ValidationException::withMessages(['vendor_id' => 'Only approved suppliers can own products.']);
        }

        return $this->context->asSystem(fn () => DB::transaction(function () use ($actor, $vendor, $data): Product {
            $name = trim((string) ($data['name'] ?? 'Untitled product'));
            $product = Product::query()->create([
                'vendor_id' => $vendor->id,
                'slug' => $this->uniqueSlug($name),
            ]);

            $revision = new ProductRevision([
                'product_id' => $product->id,
                'vendor_id' => $vendor->id,
                'number' => 1,
                'name' => $name,
            ]);
            $revision->forceFill([
                'state' => RevisionState::Draft,
                'moderation_status' => ModerationStatus::Pending,
            ])->save();

            $this->writeRevisionTree($revision, $data);
            $revision->forceFill(['content_hash' => $this->fingerprint->compute($revision->refresh())])->save();
            $product->forceFill(['working_revision_id' => $revision->id])->save();

            $this->seedInitialInventory($product, $data);

            activity('product')->causedBy($actor)->performedOn($product)->event('created')->log('Created product draft');

            return $product->refresh()->load(['workingRevision', 'liveRevision']);
        }));
    }

    public function openWorkingRevision(User $actor, Product $product): ProductRevision
    {
        Gate::forUser($actor)->authorize('update', $product);

        return $this->context->asSystem(fn () => DB::transaction(function () use ($product): ProductRevision {
            $product = Product::query()->whereKey($product->id)->lockForUpdate()->firstOrFail();

            $existing = ProductRevision::query()
                ->where('product_id', $product->id)
                ->whereIn('state', [RevisionState::Draft, RevisionState::Rejected, RevisionState::PendingApproval])
                ->lockForUpdate()
                ->first();

            if ($existing instanceof ProductRevision) {
                if ($existing->state === RevisionState::PendingApproval) {
                    throw ValidationException::withMessages(['revision' => 'Withdraw the pending revision before editing.']);
                }
                if ($product->working_revision_id !== $existing->id) {
                    $product->forceFill(['working_revision_id' => $existing->id])->save();
                }

                return $existing->refresh()->load(['specifications', 'variants', 'mediaLinks', 'offerings.priceTiers', 'offerings.customizations']);
            }

            $source = $product->liveRevision ?? $product->revisions()->orderByDesc('number')->firstOrFail();
            $nextNumber = ((int) $product->revisions()->max('number')) + 1;

            $attributes = $source->only(ProductRevision::CONTENT_FIELDS);
            $revision = new ProductRevision([
                ...$attributes,
                'product_id' => $product->id,
                'vendor_id' => $product->vendor_id,
                'number' => $nextNumber,
                'based_on_revision_id' => $product->live_revision_id,
            ]);
            $revision->forceFill([
                'state' => RevisionState::Draft,
                'moderation_status' => ModerationStatus::Pending,
            ])->save();

            $this->cloneRevisionChildren($source, $revision);
            $revision->forceFill(['content_hash' => $this->fingerprint->compute($revision->refresh())])->save();
            $product->forceFill(['working_revision_id' => $revision->id])->save();

            return $revision->refresh()->load(['specifications', 'variants', 'mediaLinks', 'offerings.priceTiers', 'offerings.customizations']);
        }));
    }

    /** @param array<string, mixed> $data */
    public function saveDraft(User $actor, ProductRevision $revision, array $data): ProductRevision
    {
        $product = $revision->product;
        Gate::forUser($actor)->authorize('update', $product);

        return $this->context->asSystem(fn () => DB::transaction(function () use ($revision, $data): ProductRevision {
            $revision = ProductRevision::query()->whereKey($revision->id)->lockForUpdate()->firstOrFail();
            if (! in_array($revision->state, [RevisionState::Draft, RevisionState::Rejected], true)) {
                throw ValidationException::withMessages(['revision' => 'Only draft or rejected revisions can be edited.']);
            }

            $this->writeRevisionTree($revision, $data);
            $revision->forceFill([
                'content_hash' => $this->fingerprint->compute($revision->refresh()),
                'moderation_status' => ModerationStatus::Pending,
            ])->save();

            return $revision->refresh()->load(['specifications', 'variants', 'mediaLinks', 'offerings.priceTiers', 'offerings.customizations']);
        }));
    }

    public function submit(User $actor, ProductRevision $revision): ProductRevision
    {
        $product = $revision->product;
        Gate::forUser($actor)->authorize('update', $product);

        return $this->context->asSystem(fn () => DB::transaction(function () use ($actor, $revision): ProductRevision {
            $product = Product::query()->whereKey($revision->product_id)->lockForUpdate()->firstOrFail();
            $vendor = Vendor::query()->whereKey($product->vendor_id)->firstOrFail();
            if ($vendor->status !== VendorStatus::Approved) {
                throw ValidationException::withMessages(['revision' => 'Only approved suppliers can submit products for review.']);
            }

            $locked = ProductRevision::query()->whereKey($revision->id)->lockForUpdate()->firstOrFail();
            if ($locked->lock_version !== $revision->lock_version) {
                throw ValidationException::withMessages(['revision' => 'Updated by someone else — refresh']);
            }
            if (! in_array($locked->state, [RevisionState::Draft, RevisionState::Rejected], true)) {
                throw ValidationException::withMessages(['revision' => 'Only a draft or rejected revision can be submitted.']);
            }

            $locked->load(['specifications', 'variants', 'mediaLinks.media', 'offerings.priceTiers', 'offerings.customizations']);
            $hash = $this->fingerprint->compute($locked);

            if ($locked->based_on_revision_id !== null) {
                $baseline = ProductRevision::query()->whereKey($locked->based_on_revision_id)->first();
                if ($baseline instanceof ProductRevision && $hash === $this->fingerprint->compute($baseline)) {
                    throw ValidationException::withMessages(['revision' => 'No changes']);
                }
            }

            $this->validateOfferings($locked);
            $findings = $this->scanText($locked);
            $this->assertNoRejectedMedia($locked);

            $moderationStatus = $findings === [] ? ModerationStatus::Clean : ModerationStatus::Flagged;
            $locked->forceFill([
                'state' => RevisionState::PendingApproval,
                'content_hash' => $hash,
                'moderation_status' => $moderationStatus,
                'submitted_by' => $actor->id,
                'submitted_at' => now(),
                'review_notes' => null,
                'lock_version' => $locked->lock_version + 1,
            ])->save();

            $product->forceFill(['working_revision_id' => $locked->id])->save();

            if ($findings !== []) {
                ModerationScan::query()->create([
                    'scannable_type' => $locked->getMorphClass(),
                    'scannable_id' => $locked->id,
                    'scanner' => 'text',
                    'status' => ScanStatus::Completed,
                    'outcome' => 'flagged',
                    'findings' => $findings,
                    'finished_at' => now(),
                ]);
            }

            if ($locked->youtube_video_id !== null) {
                RefreshYoutubeVideo::dispatch($locked->youtube_video_id)->afterCommit();
            }

            activity('product')->causedBy($actor)->performedOn($product)->withProperties(['revision' => $locked->number])
                ->event('submitted')->log('Submitted product revision for approval');

            return $locked->refresh();
        }));
    }

    public function withdraw(User $actor, ProductRevision $revision): ProductRevision
    {
        $product = $revision->product;
        Gate::forUser($actor)->authorize('update', $product);

        return $this->context->asSystem(fn () => DB::transaction(function () use ($actor, $revision): ProductRevision {
            $product = Product::query()->whereKey($revision->product_id)->lockForUpdate()->firstOrFail();
            $locked = ProductRevision::query()->whereKey($revision->id)->lockForUpdate()->firstOrFail();

            if ($locked->lock_version !== $revision->lock_version) {
                throw ValidationException::withMessages(['revision' => 'Updated by someone else — refresh']);
            }
            if ($locked->state !== RevisionState::PendingApproval) {
                throw ValidationException::withMessages(['revision' => 'Only a pending revision can be withdrawn.']);
            }

            $locked->forceFill([
                'state' => RevisionState::Withdrawn,
                'withdrawn_at' => now(),
                'lock_version' => $locked->lock_version + 1,
            ])->save();

            if ($product->working_revision_id === $locked->id) {
                $product->forceFill(['working_revision_id' => null])->save();
            }

            activity('product')->causedBy($actor)->performedOn($product)->withProperties(['revision' => $locked->number])
                ->event('withdrawn')->log('Withdrew pending product revision');

            return $locked->refresh();
        }));
    }

    public function approve(User $actor, ProductRevision $revision, bool $publish = true): Product
    {
        $product = $revision->product;
        Gate::forUser($actor)->authorize('approve', $product);

        return $this->context->asSystem(fn () => DB::transaction(function () use ($actor, $revision, $publish): Product {
            $product = Product::query()->whereKey($revision->product_id)->lockForUpdate()->firstOrFail();
            $vendor = Vendor::query()->whereKey($product->vendor_id)->lockForUpdate()->firstOrFail();
            if ($vendor->status !== VendorStatus::Approved) {
                throw ValidationException::withMessages(['product' => 'Approve the supplier before approving its products.']);
            }

            $locked = ProductRevision::query()
                ->with(['mediaLinks.media'])
                ->whereKey($revision->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->lock_version !== $revision->lock_version) {
                throw ValidationException::withMessages(['revision' => 'Updated by someone else — refresh']);
            }
            if ($locked->state !== RevisionState::PendingApproval) {
                throw ValidationException::withMessages(['revision' => 'Only a pending revision can be approved.']);
            }

            if (! in_array($locked->moderation_status, [ModerationStatus::Clean, ModerationStatus::Cleared], true)) {
                throw ValidationException::withMessages(['moderation' => 'Resolve revision moderation findings before approving.']);
            }

            foreach ($locked->mediaLinks as $link) {
                $media = $link->media;
                if (! $media instanceof Media || $media->getCustomProperty('retired', false) === true) {
                    continue;
                }
                if (! in_array($media->moderation_status, [ModerationStatus::Clean, ModerationStatus::Cleared], true)) {
                    throw ValidationException::withMessages(['moderation' => 'All attached files must finish moderation and be clean or cleared before approval.']);
                }
            }

            if ($locked->youtube_video_id !== null) {
                $video = YoutubeVideo::query()->where('video_id', $locked->youtube_video_id)->first();
                if (! $video instanceof YoutubeVideo || ! $video->isVisible()) {
                    throw ValidationException::withMessages(['youtube_video_id' => 'Review and approve the product YouTube video in Moderation before approving.']);
                }
            }

            $previousLiveId = $product->live_revision_id;
            if ($previousLiveId !== null && $previousLiveId !== $locked->id) {
                ProductRevision::query()->whereKey($previousLiveId)->update([
                    'state' => RevisionState::Superseded,
                    'superseded_at' => now(),
                ]);
            }

            $now = now();
            $shouldPublish = $publish || $product->status === ProductStatus::Published;

            $locked->forceFill([
                'state' => RevisionState::Approved,
                'reviewed_by' => $actor->id,
                'reviewed_at' => $now,
                'approved_at' => $now,
                'published_at' => $shouldPublish ? $now : null,
                'review_notes' => null,
                'lock_version' => $locked->lock_version + 1,
            ])->save();

            $productUpdates = [
                'live_revision_id' => $locked->id,
                'working_revision_id' => $product->working_revision_id === $locked->id ? null : $product->working_revision_id,
                'lock_version' => $product->lock_version + 1,
            ];
            if ($shouldPublish) {
                $productUpdates['status'] = ProductStatus::Published;
                $productUpdates['published_at'] = $now;
                $productUpdates['first_published_at'] = $product->first_published_at ?? $now;
                $productUpdates['deactivated_at'] = null;
                $productUpdates['deactivation_reason'] = null;
            }
            $product->forceFill($productUpdates)->save();

            activity('product')->causedBy($actor)->performedOn($product)
                ->withProperties(['revision' => $locked->number, 'published' => $shouldPublish])
                ->event($shouldPublish ? 'published' : 'approved')
                ->log($shouldPublish ? 'Approved and published product revision' : 'Approved product revision');

            if ($shouldPublish) {
                $this->catalog->syncProduct($product);
            }

            return $product->refresh()->load(['liveRevision', 'workingRevision']);
        }));
    }

    public function reject(User $actor, ProductRevision $revision, string $reason): ProductRevision
    {
        $product = $revision->product;
        Gate::forUser($actor)->authorize('reject', $product);

        $reason = trim($reason);
        if ($reason === '' || mb_strlen($reason) > 2000) {
            throw ValidationException::withMessages(['reason' => 'Enter a rejection reason of 1 to 2,000 characters.']);
        }

        return $this->context->asSystem(fn () => DB::transaction(function () use ($actor, $revision, $reason): ProductRevision {
            $locked = ProductRevision::query()->whereKey($revision->id)->lockForUpdate()->firstOrFail();
            if ($locked->lock_version !== $revision->lock_version) {
                throw ValidationException::withMessages(['revision' => 'Updated by someone else — refresh']);
            }
            if ($locked->state !== RevisionState::PendingApproval) {
                throw ValidationException::withMessages(['revision' => 'Only a pending revision can be rejected.']);
            }

            $locked->forceFill([
                'state' => RevisionState::Rejected,
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
                'review_notes' => $reason,
                'lock_version' => $locked->lock_version + 1,
            ])->save();

            activity('product')->causedBy($actor)->performedOn($locked->product()->firstOrFail())
                ->withProperties(['revision' => $locked->number, 'reason' => $reason])
                ->event('rejected')->log('Rejected product revision');

            return $locked->refresh();
        }));
    }

    public function setPublished(User $actor, Product $product, bool $published, ?string $reason = null): Product
    {
        if ($published) {
            Gate::forUser($actor)->authorize('update', $product);
        } elseif ($actor->isStaff()) {
            Gate::forUser($actor)->authorize('deactivate', $product);
        } else {
            Gate::forUser($actor)->authorize('update', $product);
        }

        return $this->context->asSystem(fn () => DB::transaction(function () use ($actor, $product, $published, $reason): Product {
            $locked = Product::query()->with('liveRevision.mediaLinks.media')->whereKey($product->id)->lockForUpdate()->firstOrFail();
            if ($locked->lock_version !== $product->lock_version) {
                throw ValidationException::withMessages(['product' => 'Updated by someone else — refresh']);
            }

            if ($published) {
                $live = $locked->liveRevision;
                if (! $live instanceof ProductRevision) {
                    throw ValidationException::withMessages(['product' => 'Approve a revision before publishing this product.']);
                }
                if ($locked->vendor?->status !== VendorStatus::Approved) {
                    throw ValidationException::withMessages(['product' => 'Suspended or unapproved suppliers cannot publish products.']);
                }
                if (! in_array($live->moderation_status, [ModerationStatus::Clean, ModerationStatus::Cleared], true)) {
                    throw ValidationException::withMessages(['product' => 'Resolve moderation findings before publishing.']);
                }
                foreach ($live->mediaLinks as $link) {
                    $media = $link->media;
                    if ($media instanceof Media && $media->getCustomProperty('retired', false) !== true
                        && ! in_array($media->moderation_status, [ModerationStatus::Clean, ModerationStatus::Cleared], true)) {
                        throw ValidationException::withMessages(['product' => 'All attached media must clear moderation before publishing.']);
                    }
                }
                $now = now();
                $locked->forceFill([
                    'status' => ProductStatus::Published,
                    'published_at' => $now,
                    'first_published_at' => $locked->first_published_at ?? $now,
                    'deactivated_at' => null,
                    'deactivation_reason' => null,
                    'lock_version' => $locked->lock_version + 1,
                ])->save();
            } else {
                $locked->forceFill([
                    'status' => ProductStatus::Inactive,
                    'deactivated_at' => now(),
                    'deactivation_reason' => $reason !== null ? trim($reason) : null,
                    'lock_version' => $locked->lock_version + 1,
                ])->save();
            }

            activity('product')->causedBy($actor)->performedOn($locked)
                ->event($published ? 'published' : 'deactivated')
                ->log($published ? 'Published product' : 'Deactivated product');

            $this->catalog->syncProduct($locked);

            return $locked->refresh()->load(['liveRevision', 'workingRevision']);
        }));
    }

    public function toggleFeatured(User $actor, Product $product): Product
    {
        Gate::forUser($actor)->authorize('feature', $product);

        return $this->context->asSystem(fn () => DB::transaction(function () use ($actor, $product): Product {
            $locked = Product::query()->whereKey($product->id)->lockForUpdate()->firstOrFail();
            $featured = ! $locked->is_featured;
            $locked->forceFill([
                'is_featured' => $featured,
                'featured_at' => $featured ? now() : null,
                'lock_version' => $locked->lock_version + 1,
            ])->save();

            activity('product')->causedBy($actor)->performedOn($locked)
                ->event($featured ? 'featured' : 'unfeatured')
                ->log($featured ? 'Featured product' : 'Removed featured status');

            $this->catalog->syncProduct($locked);

            return $locked->refresh();
        }));
    }

    /** @param array<string, mixed> $data */
    private function writeRevisionTree(ProductRevision $revision, array $data): void
    {
        $fields = [];
        foreach (ProductRevision::CONTENT_FIELDS as $field) {
            if (! array_key_exists($field, $data)) {
                continue;
            }
            $value = $data[$field];
            if ($field === 'description' && is_string($value)) {
                $value = Str::sanitizeHtml($value);
            } elseif ($field === 'youtube_video_id' && is_string($value)) {
                $trimmed = trim($value);
                $value = $trimmed === '' ? null : (preg_match('/^[A-Za-z0-9_-]{11}$/', $trimmed) === 1 ? $trimmed : $this->youtube->videoId($trimmed));
            } elseif ($field === 'certifications' || $field === 'tags') {
                $value = array_values(array_unique(array_filter(array_map(fn ($item): string => trim((string) $item), (array) $value), fn (string $v): bool => $v !== '')));
            } elseif (is_string($value)) {
                $trimmed = trim($value);
                $value = $trimmed === '' ? null : $trimmed;
            }
            $fields[$field] = $value;
        }

        if ($fields !== []) {
            $revision->fill($fields)->save();
        }

        if (array_key_exists('specifications', $data)) {
            $revision->specifications()->delete();
            foreach (array_values((array) $data['specifications']) as $index => $spec) {
                if (! is_array($spec) || trim((string) ($spec['name'] ?? '')) === '') {
                    continue;
                }
                $revision->specifications()->create([
                    'vendor_id' => $revision->vendor_id,
                    'group' => isset($spec['group']) && trim((string) $spec['group']) !== '' ? trim((string) $spec['group']) : null,
                    'name' => trim((string) $spec['name']),
                    'value' => trim((string) ($spec['value'] ?? '')),
                    'sort_order' => (int) ($spec['sort_order'] ?? $index),
                ]);
            }
        }

        if (array_key_exists('variants', $data)) {
            $revision->variants()->delete();
            foreach (array_values((array) $data['variants']) as $index => $variant) {
                if (! is_array($variant) || trim((string) ($variant['attribute'] ?? '')) === '') {
                    continue;
                }
                $values = array_values(array_unique(array_filter(array_map(fn ($v): string => trim((string) $v), (array) ($variant['values'] ?? [])), fn (string $v): bool => $v !== '')));
                $revision->variants()->create([
                    'vendor_id' => $revision->vendor_id,
                    'attribute' => trim((string) $variant['attribute']),
                    'values' => $values,
                    'sort_order' => (int) ($variant['sort_order'] ?? $index),
                ]);
            }
        }

        if (array_key_exists('media_links', $data)) {
            $revision->mediaLinks()->delete();
            $seenMediaIds = [];
            foreach (array_values((array) $data['media_links']) as $index => $link) {
                if (! is_array($link) || empty($link['media_id'])) {
                    continue;
                }
                $mediaId = (int) $link['media_id'];
                if (in_array($mediaId, $seenMediaIds, true)) {
                    continue;
                }
                $collection = (string) ($link['collection'] ?? 'images');
                $media = Media::query()->whereKey($mediaId)
                    ->where('vendor_id', $revision->vendor_id)
                    ->where('model_type', (new Product)->getMorphClass())
                    ->where('model_id', $revision->product_id)
                    ->where('collection_name', $collection)
                    ->first();
                if (! $media instanceof Media) {
                    throw ValidationException::withMessages(['media_links' => 'Attached files must belong to this product and match their collection.']);
                }
                $seenMediaIds[] = $mediaId;
                $revision->mediaLinks()->create([
                    'vendor_id' => $revision->vendor_id,
                    'media_id' => $mediaId,
                    'collection' => $collection,
                    'sort_order' => (int) ($link['sort_order'] ?? $index),
                    'is_primary' => (bool) ($link['is_primary'] ?? $index === 0),
                    'alt_text' => isset($link['alt_text']) && trim((string) $link['alt_text']) !== '' ? trim((string) $link['alt_text']) : null,
                ]);
            }
        }

        if (array_key_exists('offerings', $data)) {
            $revision->offerings()->delete();
            foreach ((array) $data['offerings'] as $entry) {
                if (! is_array($entry) || empty($entry['offering_type'])) {
                    continue;
                }
                $type = $entry['offering_type'] instanceof OfferingType ? $entry['offering_type'] : OfferingType::from((string) $entry['offering_type']);
                $offering = $revision->offerings()->create([
                    'vendor_id' => $revision->vendor_id,
                    'offering_type' => $type,
                    'vendor_price_min' => $this->nullableDecimal($entry['vendor_price_min'] ?? null),
                    'vendor_price_max' => $this->nullableDecimal($entry['vendor_price_max'] ?? null),
                    'moq' => max(1, (int) ($entry['moq'] ?? 1)),
                    'lead_time_min_days' => isset($entry['lead_time_min_days']) && $entry['lead_time_min_days'] !== '' ? (int) $entry['lead_time_min_days'] : null,
                    'lead_time_max_days' => isset($entry['lead_time_max_days']) && $entry['lead_time_max_days'] !== '' ? (int) $entry['lead_time_max_days'] : null,
                    'sample_available' => $type === OfferingType::WhiteLabeling && (bool) ($entry['sample_available'] ?? false),
                    'sample_vendor_price' => $type === OfferingType::WhiteLabeling ? $this->nullableDecimal($entry['sample_vendor_price'] ?? null) : null,
                    'customization_moq' => $type === OfferingType::WhiteLabeling && isset($entry['customization_moq']) && $entry['customization_moq'] !== '' ? (int) $entry['customization_moq'] : null,
                    'available_from' => $type === OfferingType::PreOrder && ! empty($entry['available_from']) ? $entry['available_from'] : null,
                    'estimated_delivery_date' => $type === OfferingType::PreOrder && ! empty($entry['estimated_delivery_date']) ? $entry['estimated_delivery_date'] : null,
                    'production_specs' => $type === OfferingType::PreOrder && isset($entry['production_specs']) ? trim((string) $entry['production_specs']) ?: null : null,
                    'package_quantity' => $type === OfferingType::ReadyToShip && isset($entry['package_quantity']) && $entry['package_quantity'] !== '' ? (int) $entry['package_quantity'] : null,
                    'notes' => isset($entry['notes']) ? trim((string) $entry['notes']) ?: null : null,
                ]);

                foreach ((array) ($entry['price_tiers'] ?? []) as $tier) {
                    if (! is_array($tier) || ! isset($tier['min_qty'], $tier['vendor_unit_price'])) {
                        continue;
                    }
                    $offering->priceTiers()->create([
                        'vendor_id' => $revision->vendor_id,
                        'min_qty' => (int) $tier['min_qty'],
                        'max_qty' => isset($tier['max_qty']) && $tier['max_qty'] !== '' ? (int) $tier['max_qty'] : null,
                        'vendor_unit_price' => $this->nullableDecimal($tier['vendor_unit_price']) ?? '0.00',
                    ]);
                }

                if ($type === OfferingType::WhiteLabeling) {
                    foreach (array_values((array) ($entry['customizations'] ?? [])) as $idx => $custom) {
                        if (! is_array($custom) || trim((string) ($custom['description'] ?? '')) === '') {
                            continue;
                        }
                        $offering->customizations()->create([
                            'vendor_id' => $revision->vendor_id,
                            'kind' => (string) ($custom['kind'] ?? 'logo'),
                            'description' => trim((string) $custom['description']),
                            'vendor_extra_charge' => $this->nullableDecimal($custom['vendor_extra_charge'] ?? null),
                            'charge_basis' => (string) ($custom['charge_basis'] ?? 'per_unit'),
                            'min_qty' => isset($custom['min_qty']) && $custom['min_qty'] !== '' ? (int) $custom['min_qty'] : null,
                            'sort_order' => (int) ($custom['sort_order'] ?? $idx),
                        ]);
                    }
                }
            }
        }
    }

    private function cloneRevisionChildren(ProductRevision $source, ProductRevision $target): void
    {
        $source->loadMissing(['specifications', 'variants', 'mediaLinks', 'offerings.priceTiers', 'offerings.customizations']);

        foreach ($source->specifications as $spec) {
            $target->specifications()->create([
                'vendor_id' => $target->vendor_id,
                'group' => $spec->group,
                'name' => $spec->name,
                'value' => $spec->value,
                'sort_order' => $spec->sort_order,
            ]);
        }

        foreach ($source->variants as $variant) {
            $target->variants()->create([
                'vendor_id' => $target->vendor_id,
                'attribute' => $variant->attribute,
                'values' => $variant->values,
                'sort_order' => $variant->sort_order,
            ]);
        }

        foreach ($source->mediaLinks as $link) {
            $target->mediaLinks()->create([
                'vendor_id' => $target->vendor_id,
                'media_id' => $link->media_id,
                'collection' => $link->collection,
                'sort_order' => $link->sort_order,
                'is_primary' => $link->is_primary,
                'alt_text' => $link->alt_text,
            ]);
        }

        foreach ($source->offerings as $offering) {
            $copy = $target->offerings()->create([
                'vendor_id' => $target->vendor_id,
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
                $copy->priceTiers()->create([
                    'vendor_id' => $target->vendor_id,
                    'min_qty' => $tier->min_qty,
                    'max_qty' => $tier->max_qty,
                    'vendor_unit_price' => $tier->vendor_unit_price,
                ]);
            }

            foreach ($offering->customizations as $custom) {
                $copy->customizations()->create([
                    'vendor_id' => $target->vendor_id,
                    'kind' => $custom->kind,
                    'description' => $custom->description,
                    'vendor_extra_charge' => $custom->vendor_extra_charge,
                    'charge_basis' => $custom->charge_basis,
                    'min_qty' => $custom->min_qty,
                    'sort_order' => $custom->sort_order,
                ]);
            }
        }
    }

    private function validateOfferings(ProductRevision $revision): void
    {
        if ($revision->offerings->isEmpty()) {
            throw ValidationException::withMessages(['offerings' => 'Select and configure at least one offering type before submitting.']);
        }

        foreach ($revision->offerings as $offering) {
            if ($offering->moq < 1) {
                throw ValidationException::withMessages(['offerings' => 'Minimum order quantity must be at least 1.']);
            }
            if ($offering->vendor_price_min !== null && (float) $offering->vendor_price_min < 0) {
                throw ValidationException::withMessages(['offerings' => 'Prices cannot be negative.']);
            }
            if ($offering->vendor_price_max !== null && ($offering->vendor_price_min === null || (float) $offering->vendor_price_max < (float) $offering->vendor_price_min)) {
                throw ValidationException::withMessages(['offerings' => 'Maximum price must be greater than or equal to the minimum price.']);
            }
            if ($offering->lead_time_min_days !== null && $offering->lead_time_max_days !== null && $offering->lead_time_max_days < $offering->lead_time_min_days) {
                throw ValidationException::withMessages(['offerings' => 'Maximum lead time must be greater than or equal to the minimum lead time.']);
            }
            if ($offering->offering_type === OfferingType::WhiteLabeling) {
                if ($offering->sample_available && $offering->sample_vendor_price !== null && (float) $offering->sample_vendor_price < 0) {
                    throw ValidationException::withMessages(['offerings' => 'Sample price cannot be negative.']);
                }
                if ($offering->customization_moq !== null && $offering->customization_moq < 1) {
                    throw ValidationException::withMessages(['offerings' => 'Customization MOQ must be at least 1.']);
                }
            }
            if ($offering->offering_type === OfferingType::PreOrder
                && $offering->available_from !== null && $offering->estimated_delivery_date !== null
                && $offering->estimated_delivery_date->lt($offering->available_from)) {
                throw ValidationException::withMessages(['offerings' => 'Estimated delivery date cannot be earlier than the available-from date.']);
            }
            if ($offering->offering_type === OfferingType::ReadyToShip && $offering->package_quantity !== null && $offering->package_quantity < 1) {
                throw ValidationException::withMessages(['offerings' => 'Package quantity must be at least 1.']);
            }

            $tiers = $offering->priceTiers->sortBy('min_qty')->values();
            $previousMax = null;
            foreach ($tiers as $index => $tier) {
                if ($tier->min_qty < 1 || (float) $tier->vendor_unit_price < 0) {
                    throw ValidationException::withMessages(['offerings' => 'Price tiers need a positive quantity and non-negative price.']);
                }
                if ($tier->max_qty !== null && $tier->max_qty < $tier->min_qty) {
                    throw ValidationException::withMessages(['offerings' => 'Tier maximum quantity must be at least its minimum quantity.']);
                }
                if ($previousMax !== null && $tier->min_qty <= $previousMax) {
                    throw ValidationException::withMessages(['offerings' => 'Price tiers must not overlap.']);
                }
                if ($tier->max_qty === null && $index !== $tiers->count() - 1) {
                    throw ValidationException::withMessages(['offerings' => 'Only the final price tier may be open-ended.']);
                }
                $previousMax = $tier->max_qty ?? PHP_INT_MAX;
            }
        }
    }

    /** @return list<array{kind: string, match: string, requires_review: bool}> */
    private function scanText(ProductRevision $revision): array
    {
        $texts = [
            $revision->name,
            $revision->short_description,
            html_entity_decode(strip_tags((string) $revision->description), ENT_QUOTES | ENT_HTML5),
            $revision->unit,
            $revision->packaging_details,
            implode(' ', array_map('strval', (array) $revision->certifications)),
            implode(' ', array_map('strval', (array) $revision->tags)),
        ];

        foreach ($revision->mediaLinks as $link) {
            $texts[] = $link->alt_text;
        }
        $description = html_entity_decode((string) $revision->description, ENT_QUOTES | ENT_HTML5);
        preg_match_all('/\b(?:href|src)\s*=\s*"([^"]*)"/i', $description, $externalLinks);
        array_push($texts, ...$externalLinks[1]);

        foreach ($revision->specifications as $spec) {
            $texts[] = $spec->group.' '.$spec->name.' '.$spec->value;
        }
        foreach ($revision->variants as $variant) {
            $texts[] = $variant->attribute.' '.implode(' ', array_map('strval', (array) $variant->values));
        }
        foreach ($revision->offerings as $offering) {
            $texts[] = (string) $offering->production_specs;
            $texts[] = (string) $offering->notes;
            foreach ($offering->customizations as $custom) {
                $texts[] = $custom->description;
            }
        }

        $flagged = [];
        foreach ($texts as $value) {
            if (! is_string($value) || trim($value) === '') {
                continue;
            }
            foreach ($this->detector->detect($value) as $finding) {
                if (! $finding['requires_review']) {
                    throw ValidationException::withMessages(['revision' => 'Remove contact details, payment handles and external links before submitting.']);
                }
                $flagged[] = $finding;
            }
        }

        return $flagged;
    }

    private function assertNoRejectedMedia(ProductRevision $revision): void
    {
        foreach ($revision->mediaLinks as $link) {
            $media = $link->media;
            if ($media instanceof Media && $media->moderation_status === ModerationStatus::Rejected) {
                throw ValidationException::withMessages(['media_links' => 'Remove rejected files before submitting this revision.']);
            }
        }
    }

    /** @param array<string, mixed> $data */
    private function seedInitialInventory(Product $product, array $data): void
    {
        foreach ((array) ($data['inventory'] ?? []) as $row) {
            if (! is_array($row) || empty($row['offering_type'])) {
                continue;
            }
            $type = $row['offering_type'] instanceof OfferingType ? $row['offering_type'] : OfferingType::from((string) $row['offering_type']);
            $kind = match ($type) {
                OfferingType::ReadyToShip => InventoryKind::Stock,
                OfferingType::PreOrder => InventoryKind::PreOrderCapacity,
                OfferingType::WhiteLabeling => InventoryKind::ProductionCapacity,
            };
            ProductInventory::query()->create([
                'product_id' => $product->id,
                'vendor_id' => $product->vendor_id,
                'offering_type' => $type,
                'kind' => $kind,
                'quantity' => max(0, (int) ($row['quantity'] ?? 0)),
                'low_stock_threshold' => isset($row['low_stock_threshold']) && $row['low_stock_threshold'] !== '' ? max(0, (int) $row['low_stock_threshold']) : null,
                'warehouse_label' => isset($row['warehouse_label']) ? trim((string) $row['warehouse_label']) ?: null : null,
                'available_from' => ! empty($row['available_from']) ? $row['available_from'] : null,
            ]);
        }
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug(Str::limit($name, 120, ''));
        $base = $base === '' ? 'product' : $base;

        return $base.'-'.Str::lower(Str::random(8));
    }

    private function nullableDecimal(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return number_format((float) $value, 2, '.', '');
    }
}

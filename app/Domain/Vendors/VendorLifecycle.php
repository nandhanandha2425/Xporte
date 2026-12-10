<?php

namespace App\Domain\Vendors;

use App\Domain\Catalog\CatalogProjector;
use App\Domain\Moderation\ContactInfoDetector;
use App\Domain\Moderation\QuarantineUploads;
use App\Domain\Products\RenditionPublisher;
use App\Enums\AccountType;
use App\Enums\ModerationStatus;
use App\Enums\UserStatus;
use App\Enums\VendorSource;
use App\Enums\VendorStatus;
use App\Jobs\RefreshYoutubeVideo;
use App\Models\Category;
use App\Models\Media;
use App\Models\User;
use App\Models\Vendor;
use App\Models\YoutubeVideo;
use App\Support\Database\DatabaseContext;
use App\Support\Database\SearchDialect;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;

final class VendorLifecycle
{
    public const int SHOWROOM_PHOTO_LIMIT = 6;

    public function __construct(
        private readonly DatabaseContext $context,
        private readonly ContactInfoDetector $detector,
        private readonly CatalogProjector $catalog,
    ) {}

    /**
     * @param  array<string, mixed>  $details
     * @param  list<UploadedFile>  $documents
     */
    public function submit(User $owner, Vendor $vendor, array $details = [], array $documents = []): Vendor
    {
        abort_unless($owner->isActive() && $owner->isVendor() && $owner->vendor_id === $vendor->id, 403);

        return $this->context->asSystem(fn () => DB::transaction(function () use ($owner, $vendor, $details, $documents): Vendor {
            $vendor = $this->lock($vendor, [VendorStatus::Draft, VendorStatus::Rejected]);
            $details = array_intersect_key($details, array_flip(['company_name', 'description', 'business_type', ...Vendor::CONTACT_FIELDS]));
            $this->checkPublicText($details['company_name'] ?? $vendor->company_name, $details['description'] ?? $vendor->description);
            foreach ($documents as $document) {
                app(QuarantineUploads::class)->store($vendor, $document, 'documents');
            }
            $this->save($vendor, $owner, 'submitted', [
                ...$details,
                'status' => VendorStatus::Pending,
                'submitted_at' => now(),
                'rejection_reason' => null,
            ]);

            return $vendor;
        }));
    }

    public function approve(User $staff, Vendor $vendor, bool $verified): void
    {
        Gate::forUser($staff)->authorize('approve', $vendor);
        if ($verified) {
            Gate::forUser($staff)->authorize('verify', $vendor);
        }

        DB::transaction(function () use ($staff, $vendor, $verified): void {
            $vendor = $this->lock($vendor, [VendorStatus::Pending]);
            $this->checkPublicText($vendor->company_name, $vendor->description);
            if ($vendor->media()->whereRaw(SearchDialect::jsonNotEquals('custom_properties', 'retired', 'true'))
                ->whereNotIn('moderation_status', [ModerationStatus::Clean, ModerationStatus::Cleared])->exists()) {
                throw ValidationException::withMessages(['vendor' => 'Resolve all supplier file findings before approval.']);
            }

            $this->save($vendor, $staff, 'approved', [
                'status' => VendorStatus::Approved,
                'approved_at' => now(),
                'verified_at' => $verified ? now() : null,
                'reviewed_by' => $staff->id,
            ]);
            $this->catalog->syncVendor($vendor);
        });
    }

    public function reject(User $staff, Vendor $vendor, string $reason): void
    {
        Gate::forUser($staff)->authorize('reject', $vendor);
        $reason = $this->reason($reason);

        DB::transaction(function () use ($staff, $vendor, $reason): void {
            $vendor = $this->lock($vendor, [VendorStatus::Pending]);
            $this->save($vendor, $staff, 'rejected', [
                'status' => VendorStatus::Rejected,
                'rejection_reason' => $reason,
                'reviewed_by' => $staff->id,
            ]);
        });
    }

    public function suspend(User $staff, Vendor $vendor, string $reason): void
    {
        Gate::forUser($staff)->authorize('suspend', $vendor);
        $reason = $this->reason($reason);

        DB::transaction(function () use ($staff, $vendor, $reason): void {
            $vendor = $this->lock($vendor, [VendorStatus::Approved]);
            DB::table('catalog_vendors')->where('vendor_id', $vendor->id)->delete();
            $this->save($vendor, $staff, 'suspended', [
                'status' => VendorStatus::Suspended,
                'suspended_at' => now(),
                'suspension_reason' => $reason,
                'reviewed_by' => $staff->id,
            ]);
        });
    }

    public function invite(User $staff, Vendor $vendor): void
    {
        Gate::forUser($staff)->authorize('invite', $vendor);

        $user = DB::transaction(function () use ($staff, $vendor): User {
            $vendor = $this->lock($vendor, [VendorStatus::Draft, VendorStatus::Pending, VendorStatus::Approved]);
            if ($vendor->source !== VendorSource::AdminCreated || $vendor->business_email === null) {
                throw ValidationException::withMessages(['vendor' => 'An admin-created supplier needs a business email before it can be invited.']);
            }

            $user = User::query()->where('email', strtolower($vendor->business_email))->first();
            if ($user !== null && (! $user->isVendor() || $user->vendor_id !== $vendor->id || $user->password !== null)) {
                throw ValidationException::withMessages(['vendor' => 'That email address is already in use.']);
            }

            if ($user === null) {
                $user = new User(['name' => $vendor->owner_name ?? $vendor->company_name, 'email' => $vendor->business_email]);
                $user->forceFill([
                    'account_type' => AccountType::Vendor,
                    'status' => UserStatus::Active,
                    'vendor_id' => $vendor->id,
                ])->save();
            }

            $this->save($vendor, $staff, 'invited', ['invited_at' => now()]);

            return $user;
        });

        $result = Password::broker()->sendResetLink(['email' => $user->email]);
        if ($result !== Password::RESET_LINK_SENT) {
            throw ValidationException::withMessages(['vendor' => __($result)]);
        }
    }

    public function retireDocument(User $staff, Vendor $vendor, int $mediaId, string $reason): void
    {
        Gate::forUser($staff)->authorize('update', $vendor);
        $reason = $this->reason($reason);

        DB::transaction(function () use ($staff, $vendor, $mediaId, $reason): void {
            $media = $vendor->media()->whereKey($mediaId)->where('collection_name', 'documents')->lockForUpdate()->first();
            if (! $media instanceof Media || $media->moderation_status === ModerationStatus::Pending) {
                throw ValidationException::withMessages(['document' => 'Select a document that has finished scanning.']);
            }
            $media->setCustomProperty('retired', true)->save();
            activity('moderation')->causedBy($staff)->performedOn($media)->withProperties(['reason' => $reason])
                ->event('retired')->log('Retired supplier document');
        });
    }

    public function queueVideo(User $staff, Vendor $vendor, string $videoId): void
    {
        Gate::forUser($staff)->authorize('update', $vendor);

        DB::transaction(function () use ($staff, $vendor, $videoId): void {
            $vendor = $this->lock($vendor, [VendorStatus::Draft, VendorStatus::Pending, VendorStatus::Approved, VendorStatus::Rejected]);
            if ($vendor->youtube_video_id !== $videoId) {
                $changes = $vendor->isApproved()
                    ? [
                        'pending_changes' => [...($vendor->pending_changes ?? []), 'youtube_video_id' => $videoId],
                        'pending_changes_submitted_at' => now(),
                    ]
                    : ['youtube_video_id' => $videoId];
                $this->save($vendor, $staff, 'video_queued', $changes);
            }

            RefreshYoutubeVideo::dispatch($videoId)->afterCommit();
        });
    }

    /**
     * @param  array<string, mixed>  $changes
     * @param  list<UploadedFile>  $showroomPhotos
     */
    public function editCompany(User $owner, Vendor $vendor, array $changes, ?UploadedFile $logo = null, ?UploadedFile $video = null, array $showroomPhotos = []): void
    {
        abort_unless($owner->isActive() && $owner->isVendor() && $owner->vendor_id === $vendor->id, 403);

        if (count($showroomPhotos) > self::SHOWROOM_PHOTO_LIMIT) {
            throw ValidationException::withMessages(['data.showroom_photos' => 'Upload up to six photos.']);
        }
        foreach ($showroomPhotos as $photo) {
            if (! in_array($photo->getMimeType(), ['image/jpeg', 'image/png', 'image/webp'], true) || $photo->getSize() > 5 * 1024 * 1024) {
                throw ValidationException::withMessages(['data.showroom_photos' => 'Use JPEG, PNG or WebP photos up to 5 MB each.']);
            }
        }

        DB::transaction(function () use ($owner, $vendor, $changes, $logo, $video, $showroomPhotos): void {
            $vendor = $this->lock($vendor, [VendorStatus::Approved]);
            $private = array_intersect_key($changes, array_flip(Vendor::CONTACT_FIELDS));
            $public = array_intersect_key($changes, array_flip(['company_name', 'description', 'business_type', 'year_established', 'youtube_video_id', 'category_ids']));
            $previous = $vendor->pending_changes ?? [];
            $pending = $previous;
            $this->checkPublicText($public['company_name'] ?? null, $public['description'] ?? null);
            foreach ($public as $field => $value) {
                $live = match ($field) {
                    'category_ids' => $vendor->categories()->orderBy('categories.id')->pluck('categories.id')->all(),
                    'business_type' => $vendor->business_type?->value,
                    default => $vendor->getAttribute($field),
                };
                if ($value === $live) {
                    unset($pending[$field]);
                } else {
                    $pending[$field] = $value;
                }
            }
            if ($logo !== null) {
                $pending['logo_media_id'] = app(QuarantineUploads::class)->store($vendor, $logo, 'pending_logo')->id;
            }
            if ($video !== null) {
                // Replaces any earlier upload: a supplier shows one clip, and the newest one wins.
                $pending['video_media_id'] = app(QuarantineUploads::class)->store($vendor, $video, 'pending_video')->id;
            }
            if ($showroomPhotos !== []) {
                $uploads = app(QuarantineUploads::class);
                $pending['showroom_photo_ids'] = array_map(
                    fn (UploadedFile $photo): int => (int) $uploads->store($vendor, $photo, 'pending_showroom_photo')->getKey(),
                    $showroomPhotos,
                );
            }
            if ($pending !== $previous) {
                $private['pending_changes'] = $pending ?: null;
                $private['pending_changes_submitted_at'] = $pending === [] ? null : now();
            }
            $this->save($vendor, $owner, 'profile_updated', $private);
            if (isset($pending['youtube_video_id']) && $pending['youtube_video_id'] !== ($previous['youtube_video_id'] ?? null)) {
                RefreshYoutubeVideo::dispatch((string) $pending['youtube_video_id'])->afterCommit();
            }
        });
    }

    public function reviewCompany(User $staff, Vendor $vendor, bool $approve): void
    {
        Gate::forUser($staff)->authorize('reviewChanges', $vendor);

        DB::transaction(function () use ($staff, $vendor, $approve): void {
            $vendor = $this->lock($vendor, [VendorStatus::Approved]);
            if (! $vendor->pending_changes) {
                throw ValidationException::withMessages(['vendor' => 'There are no company changes to review.']);
            }
            $changes = $approve ? array_intersect_key(
                $vendor->pending_changes,
                array_flip(['company_name', 'description', 'business_type', 'year_established', 'youtube_video_id']),
            ) : [];
            $this->checkPublicText($changes['company_name'] ?? null, $changes['description'] ?? null);
            if ($approve) {
                $pending = $vendor->pending_changes;
                if (isset($changes['youtube_video_id'])
                    && YoutubeVideo::query()->where('video_id', $changes['youtube_video_id'])->first()?->isVisible() !== true) {
                    throw ValidationException::withMessages(['vendor' => 'Approve the replacement video in Moderation first.']);
                }
                if (isset($pending['category_ids'])) {
                    $categoryIds = $pending['category_ids'];
                    if (Category::query()->whereIn('id', $categoryIds)->where('is_active', true)->count() !== count($categoryIds)) {
                        throw ValidationException::withMessages(['vendor' => 'Select active product categories before approving the profile.']);
                    }
                    $vendor->categories()->sync($categoryIds);
                }
                if (isset($pending['logo_media_id'])) {
                    $logo = $vendor->media()->where('collection_name', 'pending_logo')->whereKey($pending['logo_media_id'])->first();
                    if (! $logo instanceof Media || $logo->disk !== 'local'
                        || ! in_array($logo->moderation_status, [ModerationStatus::Clean, ModerationStatus::Cleared], true)) {
                        throw ValidationException::withMessages(['vendor' => 'Wait for the replacement logo to clear moderation.']);
                    }
                    $logo->forceFill(['collection_name' => 'logo'])->save();
                }
                if (isset($pending['video_media_id'])) {
                    $video = $vendor->media()->where('collection_name', 'pending_video')->whereKey($pending['video_media_id'])->first();
                    if (! $video instanceof Media || $video->disk !== 'local'
                        || ! in_array($video->moderation_status, [ModerationStatus::Clean, ModerationStatus::Cleared], true)
                        || ! in_array($video->mime_type, ['video/mp4', 'video/webm'], true)) {
                        throw ValidationException::withMessages(['vendor' => 'Watch and clear the uploaded video before approving the profile.']);
                    }
                    $video->forceFill(['collection_name' => 'video'])->save();
                }
                if (isset($pending['showroom_photo_ids'])) {
                    $this->approveShowroomPhotos($vendor, $pending['showroom_photo_ids']);
                }
            }
            $this->save($vendor, $staff, $approve ? 'profile_approved' : 'profile_rejected', [
                ...$changes,
                'pending_changes' => null,
                'pending_changes_submitted_at' => null,
            ]);
            if ($approve) {
                $this->catalog->syncVendor($vendor);
            }
        });
    }

    /** @param list<int> $ids */
    private function approveShowroomPhotos(Vendor $vendor, array $ids): void
    {
        $photos = $vendor->media()->where('collection_name', 'pending_showroom_photo')->whereKey($ids)->get();
        $renditions = app(RenditionPublisher::class);
        if ($photos->count() !== count($ids) || $photos->contains(fn (Media $photo): bool => ! $renditions->isPublishableImage($photo))) {
            throw ValidationException::withMessages(['vendor' => 'Wait for all showroom photos to clear moderation.']);
        }

        $vendor->media()->where('collection_name', 'showroom_photo')->update(['collection_name' => 'archived_showroom_photo']);
        foreach ($photos as $photo) {
            $photo->forceFill(['collection_name' => 'showroom_photo'])->save();
        }
    }

    /** @param list<VendorStatus> $allowed */
    private function lock(Vendor $original, array $allowed): Vendor
    {
        $vendor = Vendor::query()->whereKey($original->getKey())->lockForUpdate()->firstOrFail();
        if ($vendor->lock_version !== $original->lock_version || ! in_array($vendor->status, $allowed, true)) {
            throw ValidationException::withMessages(['vendor' => 'The supplier status changed. Refresh and try again.']);
        }

        return $vendor;
    }

    /** @param array<string, mixed> $changes */
    private function save(Vendor $vendor, User $actor, string $event, array $changes): void
    {
        $vendor->forceFill([...$changes, 'lock_version' => $vendor->lock_version + 1])->save();
        activity('vendor')->causedBy($actor)->performedOn($vendor)->event($event)->log('Updated supplier application');
    }

    private function checkPublicText(?string ...$fields): void
    {
        foreach ($fields as $field) {
            if ($field !== null && $this->detector->detect($field) !== []) {
                throw ValidationException::withMessages(['vendor' => 'Remove contact details and external links from the public supplier profile.']);
            }
        }
    }

    private function reason(string $reason): string
    {
        $reason = trim($reason);
        if ($reason === '' || mb_strlen($reason) > 500) {
            throw ValidationException::withMessages(['reason' => 'Enter a reason of 1 to 500 characters.']);
        }

        return $reason;
    }
}

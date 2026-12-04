<?php

namespace App\Domain\Vendors;

use App\Domain\Moderation\ContactInfoDetector;
use App\Enums\AccountType;
use App\Enums\ModerationStatus;
use App\Enums\UserStatus;
use App\Enums\VendorSource;
use App\Enums\VendorStatus;
use App\Models\Media;
use App\Models\User;
use App\Models\Vendor;
use App\Support\Database\DatabaseContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;

final class VendorLifecycle
{
    public function __construct(
        private readonly DatabaseContext $context,
        private readonly ContactInfoDetector $detector,
    ) {}

    public function submit(User $owner, Vendor $vendor): Vendor
    {
        abort_unless($owner->isActive() && $owner->isVendor() && $owner->vendor_id === $vendor->id, 403);

        return $this->context->asSystem(fn () => DB::transaction(function () use ($owner, $vendor): Vendor {
            $vendor = $this->lock($vendor, [VendorStatus::Draft, VendorStatus::Rejected]);
            $this->save($vendor, $owner, 'submitted', [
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
            if ($vendor->media()->whereRaw("(custom_properties->>'retired') IS DISTINCT FROM 'true'")
                ->whereNotIn('moderation_status', [ModerationStatus::Clean, ModerationStatus::Cleared])->exists()) {
                throw ValidationException::withMessages(['vendor' => 'Resolve all supplier file findings before approval.']);
            }

            $this->save($vendor, $staff, 'approved', [
                'status' => VendorStatus::Approved,
                'approved_at' => now(),
                'verified_at' => $verified ? now() : null,
                'reviewed_by' => $staff->id,
            ]);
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

    /** @param array<string, mixed> $changes */
    public function editCompany(User $owner, Vendor $vendor, array $changes): void
    {
        abort_unless($owner->isActive() && $owner->isVendor() && $owner->vendor_id === $vendor->id, 403);

        DB::transaction(function () use ($owner, $vendor, $changes): void {
            $vendor = $this->lock($vendor, [VendorStatus::Approved]);
            $private = array_intersect_key($changes, array_flip(Vendor::CONTACT_FIELDS));
            $public = array_intersect_key($changes, array_flip(['company_name', 'description', 'business_type', 'year_established']));
            if ($public !== []) {
                $this->checkPublicText($public['company_name'] ?? null, $public['description'] ?? null);
                $private['pending_changes'] = [...($vendor->pending_changes ?? []), ...$public];
                $private['pending_changes_submitted_at'] = now();
            }
            $this->save($vendor, $owner, 'profile_updated', $private);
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
                array_flip(['company_name', 'description', 'business_type', 'year_established']),
            ) : [];
            $this->checkPublicText($changes['company_name'] ?? null, $changes['description'] ?? null);
            $this->save($vendor, $staff, $approve ? 'profile_approved' : 'profile_rejected', [
                ...$changes,
                'pending_changes' => null,
                'pending_changes_submitted_at' => null,
            ]);
        });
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

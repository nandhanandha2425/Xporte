<?php

use App\Auth\Permissions;
use App\Auth\Roles;
use App\Enums\UserStatus;
use App\Models\Activity;
use App\Models\Banner;
use App\Models\Media;
use App\Models\Product;
use App\Models\Quotation;
use App\Models\User;
use App\Models\Vendor;
use App\Policies\ActivityPolicy;
use App\Policies\Policy;
use App\Policies\ProductPolicy;
use App\Policies\QuotationPolicy;
use App\Policies\UserPolicy;
use App\Policies\VendorPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

it('enforces self, cross-account, and immutable delete branches on UserPolicy', function (): void {
    $customer = User::factory()->create();
    $otherCustomer = User::factory()->create();
    $vendorOwner = Vendor::factory()->verified()->create();
    $vendorUser = User::factory()->vendor($vendorOwner)->create();
    $otherVendorUser = User::factory()->vendor(Vendor::factory()->verified()->create())->create();
    $staffViewer = User::factory()->staff(Roles::SUPPORT)->create(); // has CUSTOMERS_VIEW, VENDORS_VIEW; lacks STAFF_VIEW
    $staffAdmin = User::factory()->staff(Roles::ADMIN)->create();
    $staffManager = User::factory()->staff(Roles::ADMIN)->create();
    $staffManager->givePermissionTo(Permissions::STAFF_MANAGE);
    $superAdmin = User::factory()->staff(Roles::SUPER_ADMIN)->create();
    $suspendedStaff = User::factory()->staff(Roles::ADMIN)->create(['status' => UserStatus::Suspended, 'suspended_at' => now()]);

    // Self view & update allowed regardless of role
    expect(Gate::forUser($customer)->allows('view', $customer))->toBeTrue()
        ->and(Gate::forUser($customer)->allows('update', $customer))->toBeTrue()
        ->and(Gate::forUser($vendorUser)->allows('view', $vendorUser))->toBeTrue()
        ->and(Gate::forUser($vendorUser)->allows('update', $vendorUser))->toBeTrue();

    // Cross-account view follows account_type matrix
    expect(Gate::forUser($customer)->allows('view', $otherCustomer))->toBeFalse()
        ->and(Gate::forUser($staffViewer)->allows('view', $customer))->toBeTrue()
        ->and(Gate::forUser($staffViewer)->allows('view', $staffAdmin))->toBeFalse()
        ->and(Gate::forUser($staffAdmin)->allows('view', $staffViewer))->toBeTrue()
        ->and(Gate::forUser($suspendedStaff)->allows('view', $customer))->toBeFalse();

    // Vendor viewing vendor account in same company vs different company vs staff viewing vendor user
    expect(Gate::forUser($vendorUser)->allows('view', $vendorUser))->toBeTrue()
        ->and(Gate::forUser($vendorUser)->allows('view', $otherVendorUser))->toBeFalse()
        ->and(Gate::forUser($staffViewer)->allows('view', $vendorUser))->toBeTrue();

    // Cross-account update
    expect(Gate::forUser($staffAdmin)->allows('update', $customer))->toBeTrue()
        ->and(Gate::forUser($staffAdmin)->allows('update', $staffViewer))->toBeFalse()
        ->and(Gate::forUser($staffManager)->allows('update', $staffViewer))->toBeTrue()
        ->and(Gate::forUser($staffAdmin)->allows('update', $staffAdmin))->toBeTrue() // self update
        ->and(Gate::forUser($staffViewer)->allows('update', $staffAdmin))->toBeFalse();

    // Delete always denied (even super-admin bypasses only via Gate::before when non-null; policy method itself returns false)
    expect(app(UserPolicy::class)->delete($superAdmin, $customer))->toBeFalse();
});

it('keeps activity log immutable and denies deletion on products, vendors, and quotations', function (): void {
    $staff = User::factory()->staff(Roles::ADMIN)->create();
    $superAdmin = User::factory()->staff(Roles::SUPER_ADMIN)->create();

    $activity = new Activity;
    $activity->log_name = 'auth';
    $activity->description = 'test';
    $activity->save();

    $vendor = Vendor::factory()->verified()->create();
    $product = Product::factory()->for($vendor)->published()->create();
    $quotation = Quotation::factory()->create();

    expect(Gate::forUser($staff)->allows('update', $activity))->toBeFalse()
        ->and(Gate::forUser($staff)->allows('delete', $activity))->toBeFalse()
        ->and(app(ActivityPolicy::class)->update($superAdmin, $activity))->toBeFalse()
        ->and(app(ActivityPolicy::class)->delete($superAdmin, $activity))->toBeFalse()
        ->and(app(ProductPolicy::class)->delete($superAdmin, $product))->toBeFalse()
        ->and(app(VendorPolicy::class)->delete($superAdmin, $vendor))->toBeFalse()
        ->and(app(QuotationPolicy::class)->delete($superAdmin, $quotation))->toBeFalse();
});

it('authorizes MediaPolicy by quotation, offer PDF, banner content, and unknown owner types', function (): void {
    $customer = User::factory()->create();
    $otherCustomer = User::factory()->create();
    $sales = User::factory()->staff(Roles::SALES)->create(); // has QUOTATIONS_VIEW + QUOTATIONS_DOWNLOAD_PDF, lacks CONTENT_VIEW
    $catalog = User::factory()->staff(Roles::CATALOG)->create(); // lacks QUOTATIONS_VIEW, QUOTATIONS_DOWNLOAD_PDF, CONTENT_VIEW
    $support = User::factory()->staff(Roles::SUPPORT)->create(); // has CONTENT_VIEW & QUOTATIONS_VIEW, lacks QUOTATIONS_DOWNLOAD_PDF

    $quotation = Quotation::factory()->create(['customer_id' => $customer->id]);
    $offer = $quotation->offers()->create([
        'customer_id' => $customer->id,
        'revision' => 1,
        'number' => $quotation->code.'-R1',
        'valid_until' => today()->addWeek(),
    ]);
    $banner = Banner::query()->create([
        'title' => 'Hero',
        'image_path' => 'banners/hero.webp',
        'sort_order' => 1,
        'is_active' => true,
    ]);

    $makeMedia = static function (string $morphClass, int $modelId, ?int $customerId = null): Media {
        $media = new Media;
        $media->forceFill([
            'uuid' => (string) Str::uuid(),
            'model_type' => $morphClass,
            'model_id' => $modelId,
            'customer_id' => $customerId,
            'collection_name' => 'files',
            'name' => 'doc',
            'file_name' => 'doc.pdf',
            'disk' => 'local',
            'conversions_disk' => 'local',
            'mime_type' => 'application/pdf',
            'size' => 100,
            'manipulations' => [],
            'custom_properties' => [],
            'generated_conversions' => [],
            'responsive_images' => [],
        ])->save();

        return $media;
    };

    $quotationMedia = $makeMedia($quotation->getMorphClass(), $quotation->id, $customer->id);
    $offerPdfMedia = $makeMedia($offer->getMorphClass(), $offer->id, null);
    $bannerMedia = $makeMedia($banner->getMorphClass(), $banner->id, null);
    $unknownMedia = $makeMedia('faq', 1, null);

    expect(Gate::forUser($customer)->allows('view', $quotationMedia))->toBeTrue()
        ->and(Gate::forUser($otherCustomer)->allows('view', $quotationMedia))->toBeFalse()
        ->and(Gate::forUser($sales)->allows('view', $quotationMedia))->toBeTrue()
        ->and(Gate::forUser($catalog)->allows('view', $quotationMedia))->toBeFalse()
        ->and(Gate::forUser($sales)->allows('view', $offerPdfMedia))->toBeTrue()
        ->and(Gate::forUser($support)->allows('view', $offerPdfMedia))->toBeFalse()
        ->and(Gate::forUser($support)->allows('view', $bannerMedia))->toBeTrue()
        ->and(Gate::forUser($sales)->allows('view', $bannerMedia))->toBeFalse()
        ->and(Gate::forUser($sales)->allows('view', $unknownMedia))->toBeFalse();
});

it('throws LogicException when a Policy subclass invokes an unmapped staff ability', function (): void {
    $staff = User::factory()->staff(Roles::ADMIN)->create();
    $policy = new class extends Policy
    {
        public static function staffAbilities(): array
        {
            return [];
        }

        public function callUnknown(User $user): bool
        {
            return $this->staffMay($user, 'unmapped');
        }
    };

    expect(fn () => $policy->callUnknown($staff))->toThrow(LogicException::class);
});

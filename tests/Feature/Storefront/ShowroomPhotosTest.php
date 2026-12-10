<?php

use App\Auth\Roles;
use App\Domain\Catalog\CatalogProjector;
use App\Domain\Moderation\ReviewUpload;
use App\Domain\Vendors\VendorLifecycle;
use App\Enums\ModerationStatus;
use App\Enums\ReviewDecision;
use App\Jobs\ScanUpload;
use App\Models\ModerationScan;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

it('publishes a supplier showroom photo only after moderation and profile approval', function (): void {
    config(['marketplace.uploads.profile' => 'shared']);
    Queue::fake();
    Storage::fake('quarantine');
    Storage::fake('local');
    Storage::fake('public');

    $vendor = Vendor::factory()->create()->fresh();
    $supplier = User::factory()->vendor($vendor)->create();
    $staff = User::factory()->staff(Roles::ADMIN)->create();
    $lifecycle = app(VendorLifecycle::class);
    app(CatalogProjector::class)->syncVendor($vendor);

    $lifecycle->editCompany($supplier, $vendor, [], showroomPhotos: [UploadedFile::fake()->image('showroom.jpg', 32, 32)]);
    $vendor->refresh();
    $photo = $vendor->media()->where('collection_name', 'pending_showroom_photo')->sole();
    $projected = DB::table('catalog_vendors')->where('vendor_id', $vendor->id);
    expect($vendor->pending_changes['showroom_photo_ids'])->toBe([$photo->id])
        ->and(json_decode($projected->value('showroom_images'), true))->toBe([]);
    expect(fn () => $lifecycle->reviewCompany($staff, $vendor, true))->toThrow(ValidationException::class);

    $scan = ModerationScan::query()->where('scannable_type', $photo->getMorphClass())->where('scannable_id', $photo->id)->sole();
    app()->call([new ScanUpload($scan->id), 'handle']);
    expect($photo->refresh()->moderation_status)->toBe(ModerationStatus::Flagged);
    app(ReviewUpload::class)->decide($staff, $scan, ReviewDecision::Cleared, 'Reviewed the showroom photo.');
    expect(json_decode($projected->value('showroom_images'), true))->toBe([]);

    $lifecycle->reviewCompany($staff, $vendor->refresh(), true);
    $rendition = 'vendors/'.$vendor->id.'/showroom/'.$photo->uuid.'.webp';
    Storage::disk('public')->assertExists($rendition);
    expect(json_decode($projected->value('showroom_images'), true))->toBe(['/storage/'.$rendition]);
});

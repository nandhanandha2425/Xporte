<?php

use App\Auth\Roles;
use App\Domain\Catalog\CatalogProjector;
use App\Domain\Moderation\ApprovedImagePublisher;
use App\Domain\Moderation\ReviewProductText;
use App\Domain\Moderation\ReviewUpload;
use App\Domain\Moderation\ReviewVideo;
use App\Enums\ModerationStatus;
use App\Enums\ReviewDecision;
use App\Enums\RevisionState;
use App\Enums\ScanStatus;
use App\Enums\YoutubeVideoStatus;
use App\Models\Media;
use App\Models\ModerationReview;
use App\Models\ModerationScan;
use App\Models\Product;
use App\Models\User;
use App\Models\Vendor;
use App\Models\YoutubeVideo;
use App\Support\Database\Dialect;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

// These flows upload files and publish them, which requires the ClamAV/OCR pipeline in the container image.
// Shared hosting has no such pipeline: images are held for staff review instead (UPLOAD_MODERATION_PROFILE=shared),
// so the auto-clean path asserted here cannot occur there. Skipped rather than weakened.
beforeEach(function (): void {
    if (! Dialect::hasModerationTooling()) {
        $this->markTestSkipped('Requires the container moderation pipeline (ClamAV, Tesseract, zbar).');
    }
});

function moderationImageMedia(Vendor $vendor, int $width = 80, int $height = 60, ModerationStatus $status = ModerationStatus::Clean): Media
{
    /** @var Media $media */
    $media = $vendor->addMedia(UploadedFile::fake()->image('photo.png', $width, $height))
        ->toMediaCollection('logo', 'local');
    $media->forceFill(['moderation_status' => $status])->save();

    return $media->fresh();
}

it('publishes and downscales oversized clean images while rejecting unsafe or missing files', function (): void {
    Storage::fake('local');
    Storage::fake('public');

    $vendor = Vendor::factory()->verified()->create();
    $publisher = app(ApprovedImagePublisher::class);

    $pending = moderationImageMedia($vendor, status: ModerationStatus::Pending);
    expect(fn () => $publisher->publish($pending, 'vendors'))
        ->toThrow(ValidationException::class, 'complete moderation before publishing');

    $wrongMime = moderationImageMedia($vendor, status: ModerationStatus::Clean);
    $wrongMime->forceFill(['mime_type' => 'application/pdf'])->save();
    expect(fn () => $publisher->publish($wrongMime->fresh(), 'vendors'))
        ->toThrow(ValidationException::class, 'complete moderation before publishing');

    $missing = moderationImageMedia($vendor, status: ModerationStatus::Clean);
    Storage::disk('local')->delete($missing->getPathRelativeToRoot());
    expect(fn () => $publisher->publish($missing, 'vendors'))
        ->toThrow(ValidationException::class, 'missing or unreadable');

    $corrupt = moderationImageMedia($vendor, status: ModerationStatus::Clean);
    file_put_contents(Storage::disk('local')->path($corrupt->getPathRelativeToRoot()), 'corrupt-bytes');
    expect(fn () => $publisher->publish($corrupt, 'vendors'))
        ->toThrow(ValidationException::class, 'missing or unreadable');

    $oversized = moderationImageMedia($vendor, width: 2200, height: 1100, status: ModerationStatus::Cleared);
    $publishedPath = $publisher->publish($oversized, 'vendors/'.$vendor->id);

    Storage::disk('public')->assertExists($publishedPath);
    $dimensions = getimagesizefromstring((string) Storage::disk('public')->get($publishedPath));
    expect($dimensions)->not->toBeFalse()
        ->and($dimensions[0])->toBe(1920)
        ->and($dimensions[1])->toBe(960);
});

it('validates and records ReviewUpload decisions for flagged and invalid scans', function (): void {
    Storage::fake('local');
    $reviewer = User::factory()->staff(Roles::CATALOG)->create()->fresh();
    $vendor = Vendor::factory()->verified()->create();
    $review = app(ReviewUpload::class);

    $flagged = moderationImageMedia($vendor, status: ModerationStatus::Flagged);
    $incompleteScan = ModerationScan::query()->create([
        'scannable_type' => $flagged->getMorphClass(),
        'scannable_id' => $flagged->id,
        'scanner' => 'ocr',
        'status' => ScanStatus::Running,
    ]);
    $completedScan = ModerationScan::query()->create([
        'scannable_type' => $flagged->getMorphClass(),
        'scannable_id' => $flagged->id,
        'scanner' => 'ocr',
        'status' => ScanStatus::Completed,
        'outcome' => 'flagged',
        'findings' => [['kind' => 'phone', 'match' => '9876543210']],
    ]);

    expect(fn () => $review->decide($reviewer, $completedScan, ReviewDecision::Cleared, '   '))
        ->toThrow(ValidationException::class, 'review reason')
        ->and(fn () => $review->decide($reviewer, $completedScan, ReviewDecision::Cleared, str_repeat('a', 1001)))
        ->toThrow(ValidationException::class, 'review reason')
        ->and(fn () => $review->decide($reviewer, $incompleteScan, ReviewDecision::Cleared, 'Check incomplete'))
        ->toThrow(ValidationException::class, 'Only flagged files')
        ->and(fn () => $review->decide($reviewer, $completedScan, ReviewDecision::Redacted, 'Cannot redact here'))
        ->toThrow(ValidationException::class, 'Choose Clear or Reject');

    $review->decide($reviewer, $completedScan, ReviewDecision::Cleared, 'Watermark verified false positive.');
    expect($flagged->fresh()->moderation_status)->toBe(ModerationStatus::Cleared)
        ->and(fn () => $review->decide($reviewer, $completedScan, ReviewDecision::Rejected, 'Already cleared'))
        ->toThrow(ValidationException::class, 'Only flagged files');

    $second = moderationImageMedia($vendor, status: ModerationStatus::Flagged);
    $secondScan = ModerationScan::query()->create([
        'scannable_type' => $second->getMorphClass(),
        'scannable_id' => $second->id,
        'scanner' => 'qr',
        'status' => ScanStatus::Completed,
        'outcome' => 'flagged',
    ]);
    $review->decide($reviewer, $secondScan, ReviewDecision::Rejected, 'External contact QR detected.');
    expect($second->fresh()->moderation_status)->toBe(ModerationStatus::Rejected)
        ->and(ModerationReview::query()->count())->toBe(2);
});

it('validates and clears flagged product text scans via ReviewProductText', function (): void {
    $reviewer = User::factory()->staff(Roles::CATALOG)->create()->fresh();
    $vendor = Vendor::factory()->verified()->create();
    $product = Product::factory()->for($vendor)->published()->create();
    $revision = $product->liveRevision()->firstOrFail();
    $revision->forceFill([
        'state' => RevisionState::PendingApproval,
        'moderation_status' => ModerationStatus::Flagged,
    ])->save();

    $nonTextScan = ModerationScan::query()->create([
        'scannable_type' => $revision->getMorphClass(),
        'scannable_id' => $revision->id,
        'scanner' => 'clamav',
        'status' => ScanStatus::Completed,
        'outcome' => 'flagged',
    ]);
    $vendorScan = ModerationScan::query()->create([
        'scannable_type' => $vendor->getMorphClass(),
        'scannable_id' => $vendor->id,
        'scanner' => 'text',
        'status' => ScanStatus::Completed,
        'outcome' => 'flagged',
    ]);
    $olderTextScan = ModerationScan::query()->create([
        'scannable_type' => $revision->getMorphClass(),
        'scannable_id' => $revision->id,
        'scanner' => 'text',
        'status' => ScanStatus::Completed,
        'outcome' => 'flagged',
    ]);
    $latestTextScan = ModerationScan::query()->create([
        'scannable_type' => $revision->getMorphClass(),
        'scannable_id' => $revision->id,
        'scanner' => 'text',
        'status' => ScanStatus::Completed,
        'outcome' => 'flagged',
    ]);

    $review = app(ReviewProductText::class);

    expect(fn () => $review->clear($reviewer, $latestTextScan, ''))
        ->toThrow(ValidationException::class, 'review reason')
        ->and(fn () => $review->clear($reviewer, $latestTextScan, str_repeat('x', 1001)))
        ->toThrow(ValidationException::class, 'review reason')
        ->and(fn () => $review->clear($reviewer, $nonTextScan, 'Wrong scanner'))
        ->toThrow(ValidationException::class, 'completed product text scan')
        ->and(fn () => $review->clear($reviewer, $vendorScan, 'Wrong type'))
        ->toThrow(ValidationException::class, 'completed product text scan')
        ->and(fn () => $review->clear($reviewer, $olderTextScan, 'Superseded scan'))
        ->toThrow(ValidationException::class, 'no longer awaiting review');

    $review->clear($reviewer, $latestTextScan, 'False positive industrial SKU identifier.');
    expect($revision->fresh()->moderation_status)->toBe(ModerationStatus::Cleared)
        ->and(fn () => $review->clear($reviewer, $latestTextScan, 'Already cleared'))
        ->toThrow(ValidationException::class, 'no longer awaiting review');
});

it('validates ReviewVideo prerequisites and removes rejected videos from catalog projections', function (): void {
    $reviewer = User::factory()->staff(Roles::CATALOG)->create()->fresh();
    $vendor = Vendor::factory()->verified()->create(['youtube_video_id' => 'VidReject99']);
    $product = Product::factory()->for($vendor)->published()->create();

    app(CatalogProjector::class)->syncVendor($vendor);
    app(CatalogProjector::class)->syncProduct($product);
    DB::table('catalog_vendors')->where('vendor_id', $vendor->id)->update(['youtube_video_id' => 'VidReject99']);
    DB::table('catalog_products')->where('product_id', $product->id)->update(['youtube_video_id' => 'VidReject99']);

    $video = YoutubeVideo::query()->create([
        'video_id' => 'VidReject99',
        'title' => 'Factory walkthrough',
        'channel_title' => 'Supplier Channel',
        'status' => YoutubeVideoStatus::Pending,
        'is_public' => false,
        'is_embeddable' => false,
    ]);

    $nonVideoScan = ModerationScan::query()->create([
        'scannable_type' => $vendor->getMorphClass(),
        'scannable_id' => $vendor->id,
        'scanner' => 'youtube',
        'status' => ScanStatus::Completed,
    ]);
    $olderVideoScan = ModerationScan::query()->create([
        'scannable_type' => $video->getMorphClass(),
        'scannable_id' => $video->id,
        'scanner' => 'youtube',
        'status' => ScanStatus::Completed,
    ]);
    $latestVideoScan = ModerationScan::query()->create([
        'scannable_type' => $video->getMorphClass(),
        'scannable_id' => $video->id,
        'scanner' => 'youtube',
        'status' => ScanStatus::Running,
    ]);

    $review = app(ReviewVideo::class);

    expect(fn () => $review->decide($reviewer, $nonVideoScan, ReviewDecision::Rejected, false, 'Wrong model'))
        ->toThrow(ValidationException::class, 'belong to a video')
        ->and(fn () => $review->decide($reviewer, $olderVideoScan, ReviewDecision::Rejected, false, 'Old scan'))
        ->toThrow(ValidationException::class, 'latest completed scan')
        ->and(fn () => $review->decide($reviewer, $latestVideoScan, ReviewDecision::Rejected, false, 'Still running'))
        ->toThrow(ValidationException::class, 'latest completed scan');

    $latestVideoScan->forceFill(['status' => ScanStatus::Completed])->save();

    expect(fn () => $review->decide($reviewer, $latestVideoScan, ReviewDecision::Cleared, false, 'Unconfirmed'))
        ->toThrow(ValidationException::class, 'Confirm the video is public')
        ->and(fn () => $review->decide($reviewer, $latestVideoScan, ReviewDecision::Rejected, false, '   '))
        ->toThrow(ValidationException::class, 'record your reason');

    $review->decide($reviewer, $latestVideoScan, ReviewDecision::Rejected, false, 'Watermark displays direct phone number.');

    expect($video->fresh()->status)->toBe(YoutubeVideoStatus::Rejected)
        ->and(DB::table('catalog_vendors')->where('vendor_id', $vendor->id)->value('youtube_video_id'))->toBeNull()
        ->and(DB::table('catalog_products')->where('product_id', $product->id)->value('youtube_video_id'))->toBeNull();
});

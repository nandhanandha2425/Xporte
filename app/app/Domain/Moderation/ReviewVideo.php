<?php

namespace App\Domain\Moderation;

use App\Domain\Catalog\CatalogProjector;
use App\Enums\ProductStatus;
use App\Enums\ReviewDecision;
use App\Enums\ScanStatus;
use App\Enums\VendorStatus;
use App\Enums\YoutubeVideoStatus;
use App\Models\ModerationReview;
use App\Models\ModerationScan;
use App\Models\Product;
use App\Models\User;
use App\Models\Vendor;
use App\Models\YoutubeVideo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class ReviewVideo
{
    public function __construct(private readonly CatalogProjector $catalog) {}

    public function decide(User $reviewer, ModerationScan $scan, ReviewDecision $decision, bool $manuallyConfirmed, string $reason): void
    {
        Gate::forUser($reviewer)->authorize('review', $scan);

        $videoId = DB::transaction(function () use ($reviewer, $scan, $decision, $manuallyConfirmed, $reason): string {
            if ($scan->scannable_type !== (new YoutubeVideo)->getMorphClass()) {
                throw ValidationException::withMessages(['video' => 'This scan does not belong to a video.']);
            }
            $video = YoutubeVideo::query()->whereKey($scan->scannable_id)->lockForUpdate()->firstOrFail();
            $latest = ModerationScan::query()->whereMorphedTo('scannable', $video)->latest('id')->firstOrFail();
            if ($latest->isNot($scan) || $latest->status !== ScanStatus::Completed) {
                throw ValidationException::withMessages(['video' => 'Review the latest completed scan.']);
            }
            if ($decision === ReviewDecision::Cleared
                && (! $manuallyConfirmed || $video->is_public === false || $video->is_embeddable !== true || $latest->findings !== [])) {
                throw ValidationException::withMessages(['video' => 'Confirm the video is public, playable and free of contact information.']);
            }
            if (! in_array($decision, [ReviewDecision::Cleared, ReviewDecision::Rejected], true) || trim($reason) === '') {
                throw ValidationException::withMessages(['reason' => 'Choose a decision and record your reason.']);
            }

            $approved = $decision === ReviewDecision::Cleared;
            $video->forceFill([
                'status' => $approved ? YoutubeVideoStatus::Approved : YoutubeVideoStatus::Rejected,
                'is_public' => $approved ? true : $video->is_public,
                'approved_by' => $approved ? $reviewer->id : null,
                'approved_at' => $approved ? now() : null,
            ])->save();
            ModerationReview::query()->create([
                'reviewable_type' => $video->getMorphClass(), 'reviewable_id' => $video->id,
                'scan_id' => $scan->id, 'decision' => $decision, 'reason' => $reason, 'reviewer_id' => $reviewer->id,
            ]);
            if (! $approved) {
                DB::table('catalog_vendors')->where('youtube_video_id', $video->video_id)->update(['youtube_video_id' => null]);
                DB::table('catalog_products')->where('youtube_video_id', $video->video_id)->update(['youtube_video_id' => null]);
            }
            activity('moderation')->causedBy($reviewer)->performedOn($video)->event($decision->value)->log('Reviewed supplier video');

            return $video->video_id;
        });

        if ($decision === ReviewDecision::Cleared) {
            Vendor::query()->where('status', VendorStatus::Approved)->where('youtube_video_id', $videoId)
                ->each(fn (Vendor $vendor) => $this->catalog->syncVendor($vendor));
            Product::query()->where('status', ProductStatus::Published)
                ->whereHas('liveRevision', fn ($query) => $query->where('youtube_video_id', $videoId))
                ->each(fn (Product $product) => $this->catalog->syncProduct($product));
        }
    }
}

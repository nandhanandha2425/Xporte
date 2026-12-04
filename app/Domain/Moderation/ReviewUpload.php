<?php

namespace App\Domain\Moderation;

use App\Enums\ModerationStatus;
use App\Enums\ReviewDecision;
use App\Enums\ScanStatus;
use App\Models\Media;
use App\Models\ModerationReview;
use App\Models\ModerationScan;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class ReviewUpload
{
    public function decide(User $reviewer, ModerationScan $scan, ReviewDecision $decision, string $reason): void
    {
        Gate::forUser($reviewer)->authorize('review', $scan);
        $reason = trim($reason);
        if ($reason === '' || mb_strlen($reason) > 1000) {
            throw ValidationException::withMessages(['reason' => 'Enter a review reason of 1 to 1,000 characters.']);
        }

        DB::transaction(function () use ($reviewer, $scan, $decision, $reason): void {
            $scan = ModerationScan::query()->whereKey($scan->getKey())->lockForUpdate()->firstOrFail();
            $media = $scan->scannable;
            if ($scan->status !== ScanStatus::Completed || ! $media instanceof Media
                || $media->moderation_status !== ModerationStatus::Flagged) {
                throw ValidationException::withMessages(['decision' => 'Only flagged files with a completed scan can be reviewed.']);
            }

            $status = match ($decision) {
                ReviewDecision::Cleared => ModerationStatus::Cleared,
                ReviewDecision::Rejected => ModerationStatus::Rejected,
                default => throw ValidationException::withMessages(['decision' => 'Choose Clear or Reject for this file.']),
            };
            $media->forceFill(['moderation_status' => $status])->save();
            ModerationReview::query()->create([
                'reviewable_type' => $media->getMorphClass(),
                'reviewable_id' => $media->getKey(),
                'scan_id' => $scan->getKey(),
                'decision' => $decision,
                'reason' => $reason,
                'reviewer_id' => $reviewer->id,
            ]);
            activity('moderation')->causedBy($reviewer)->performedOn($media)->event($decision->value)->log('Reviewed uploaded file');
        });
    }
}

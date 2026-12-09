<?php

namespace App\Domain\Moderation;

use App\Enums\ModerationStatus;
use App\Enums\ReviewDecision;
use App\Enums\RevisionState;
use App\Enums\ScanStatus;
use App\Models\ModerationReview;
use App\Models\ModerationScan;
use App\Models\ProductRevision;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class ReviewProductText
{
    public function clear(User $reviewer, ModerationScan $scan, string $reason): void
    {
        Gate::forUser($reviewer)->authorize('review', $scan);
        $reason = trim($reason);
        if ($reason === '' || mb_strlen($reason) > 1000) {
            throw ValidationException::withMessages(['reason' => 'Enter a review reason of 1 to 1,000 characters.']);
        }

        DB::transaction(function () use ($reviewer, $scan, $reason): void {
            $target = $scan->scannable;
            if (! $target instanceof ProductRevision || $scan->scanner !== 'text' || $scan->status !== ScanStatus::Completed) {
                throw ValidationException::withMessages(['revision' => 'Select a completed product text scan.']);
            }
            $revision = ProductRevision::query()->whereKey($target->id)->lockForUpdate()->firstOrFail();
            $latest = ModerationScan::query()->whereMorphedTo('scannable', $revision)->where('scanner', 'text')->latest('id')->first();
            if ($latest === null || $latest->isNot($scan) || $revision->state !== RevisionState::PendingApproval
                || $revision->moderation_status !== ModerationStatus::Flagged) {
                throw ValidationException::withMessages(['revision' => 'This text scan is no longer awaiting review.']);
            }

            $revision->forceFill(['moderation_status' => ModerationStatus::Cleared])->save();
            ModerationReview::query()->create([
                'reviewable_type' => $revision->getMorphClass(), 'reviewable_id' => $revision->id,
                'scan_id' => $scan->id, 'decision' => ReviewDecision::Cleared, 'reason' => $reason, 'reviewer_id' => $reviewer->id,
            ]);
            activity('moderation')->causedBy($reviewer)->performedOn($revision)->event('cleared')->log('Reviewed product text');
        });
    }
}

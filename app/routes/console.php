<?php

use App\Domain\Products\LowInventoryAlerts;
use App\Enums\YoutubeVideoStatus;
use App\Jobs\RefreshYoutubeVideo;
use App\Models\YoutubeVideo;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
 * Every task is invoked by `schedule:run` from cron, once a minute, on both deployments (a `schedule:work` daemon in
 * the container image, a Cron Job on Hostinger). That means the overlap lock has to expire far sooner than Laravel's
 * default of 1,440 minutes: a run that dies without releasing its mutex would otherwise block the task for a full
 * day on the cron host, where nothing else retries it. Each expiry below is a small multiple of the expected run.
 */

Schedule::call(function (): void {
    YoutubeVideo::query()->whereIn('status', [YoutubeVideoStatus::Approved, YoutubeVideoStatus::ChangedAfterApproval])
        ->select(['id', 'video_id'])->eachById(fn (YoutubeVideo $video) => RefreshYoutubeVideo::dispatch($video->video_id));
})->name('refresh-youtube-moderation')->daily()->withoutOverlapping(expiresAt: 30);

// The whole catalog projection. Rebuilds in place, one product at a time, but can run for minutes on a large
// catalog, so it keeps the longest expiry of the set while still recovering the same day.
Schedule::command('catalog:rebuild')->daily()->withoutOverlapping(expiresAt: 120);

Schedule::call(fn () => app(LowInventoryAlerts::class)->notify())
    ->name('low-inventory-alerts')->daily()->withoutOverlapping(expiresAt: 60);

Schedule::command('quotation:maintenance deadlines')->everyFifteenMinutes()->withoutOverlapping(expiresAt: 10);
Schedule::command('quotation:maintenance follow-ups')->everyFifteenMinutes()->withoutOverlapping(expiresAt: 10);
Schedule::command('quotation:maintenance offers')->hourly()->withoutOverlapping(expiresAt: 10);
Schedule::command('quotation:maintenance retention')->hourly()->withoutOverlapping(expiresAt: 20);

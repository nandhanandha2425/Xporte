<?php

use App\Enums\YoutubeVideoStatus;
use App\Jobs\RefreshYoutubeVideo;
use App\Models\YoutubeVideo;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::call(function (): void {
    YoutubeVideo::query()->whereIn('status', [YoutubeVideoStatus::Approved, YoutubeVideoStatus::ChangedAfterApproval])
        ->select(['id', 'video_id'])->eachById(fn (YoutubeVideo $video) => RefreshYoutubeVideo::dispatch($video->video_id));
})->name('refresh-youtube-moderation')->daily()->withoutOverlapping();

Schedule::command('catalog:rebuild')->daily()->withoutOverlapping();

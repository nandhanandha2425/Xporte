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

Schedule::call(function (): void {
    YoutubeVideo::query()->whereIn('status', [YoutubeVideoStatus::Approved, YoutubeVideoStatus::ChangedAfterApproval])
        ->select(['id', 'video_id'])->eachById(fn (YoutubeVideo $video) => RefreshYoutubeVideo::dispatch($video->video_id));
})->name('refresh-youtube-moderation')->daily()->withoutOverlapping();

Schedule::command('catalog:rebuild')->daily()->withoutOverlapping();

Schedule::call(fn () => app(LowInventoryAlerts::class)->notify())->name('low-inventory-alerts')->daily()->withoutOverlapping();

Schedule::command('quotation:maintenance deadlines')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('quotation:maintenance follow-ups')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('quotation:maintenance offers')->hourly()->withoutOverlapping();
Schedule::command('quotation:maintenance retention')->hourly()->withoutOverlapping();

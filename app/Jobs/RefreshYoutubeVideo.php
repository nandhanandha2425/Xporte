<?php

namespace App\Jobs;

use App\Domain\Moderation\Scanners\YouTube;
use App\Enums\ScanStatus;
use App\Models\ModerationScan;
use App\Models\YoutubeVideo;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Validation\ValidationException;

final class RefreshYoutubeVideo implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 60;

    public int $timeout = 60;

    public function __construct(public readonly string $videoId) {}

    public function uniqueId(): string
    {
        return $this->videoId;
    }

    public function handle(YouTube $youtube): void
    {
        try {
            $youtube->check($this->videoId);
        } catch (ValidationException $exception) {
            $video = YoutubeVideo::query()->firstOrCreate(['video_id' => $this->videoId]);
            ModerationScan::query()->create([
                'scannable_type' => $video->getMorphClass(),
                'scannable_id' => $video->id,
                'scanner' => 'youtube',
                'status' => ScanStatus::Failed,
                'error' => $exception->errors()['video'][0],
                'finished_at' => now(),
            ]);
        }
    }
}

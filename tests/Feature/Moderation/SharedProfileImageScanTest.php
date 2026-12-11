<?php

use App\Domain\Moderation\ModerationPipeline;
use App\Domain\Moderation\RejectedUpload;
use Illuminate\Support\Facades\File;

// The shared-hosting profile and the free Render preview run no ClamAV daemon. An image must still be accepted
// (re-encoded and held for staff review) instead of being rejected because the daemon cannot be reached.
beforeEach(function (): void {
    config(['marketplace.uploads.profile' => 'shared']);

    $this->directory = sys_get_temp_dir().'/shared-profile-'.bin2hex(random_bytes(8));
    mkdir($this->directory, 0700);

    $this->source = $this->directory.'/photo.png';
    $image = imagecreatetruecolor(8, 8);
    imagepng($image, $this->source);
    imagedestroy($image);

    // Nothing listens here, so any attempt to reach ClamAV fails, as it does where no daemon runs.
    config(['marketplace.clamav.host' => '127.0.0.1', 'marketplace.clamav.port' => 1]);
});

afterEach(fn () => File::deleteDirectory($this->directory));

it('accepts an image on the shared profile without a ClamAV daemon and holds it for review', function (): void {
    $result = app(ModerationPipeline::class)->scan($this->source, 'photo.png', $this->directory);

    expect($result['extension'])->toBe('png')
        ->and($result['findings'])->not->toBeEmpty()
        ->and(collect($result['findings'])->contains(fn (array $finding): bool => $finding['requires_review']))->toBeTrue();
});

it('still refuses a video on the shared profile, where it could not be scanned', function (): void {
    $video = $this->directory.'/clip.mp4';
    file_put_contents($video, str_repeat("\0", 32).'ftypisom'.str_repeat("\0", 64));

    app(ModerationPipeline::class)->scan($video, 'clip.mp4', $this->directory);
})->throws(RejectedUpload::class);

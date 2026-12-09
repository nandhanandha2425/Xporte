<?php

use App\Auth\Roles;
use App\Domain\Moderation\ReviewVideo;
use App\Domain\Moderation\Scanners\YouTube;
use App\Enums\ReviewDecision;
use App\Enums\YoutubeVideoStatus;
use App\Models\ModerationScan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

it('accepts YouTube links and rejects other hosts', function () {
    $youtube = app(YouTube::class);
    expect($youtube->videoId('https://www.youtube.com/watch?v=VideoID1234'))->toBe('VideoID1234')
        ->and($youtube->videoId('https://youtu.be/VideoID1234'))->toBe('VideoID1234')
        ->and(fn () => $youtube->videoId('https://videos.example.test/VideoID1234'))->toThrow(ValidationException::class);
});

it('keeps an approved video visible after a clean change and hides changed contact information', function () {
    Http::preventStrayRequests();
    config(['marketplace.youtube_key' => null]);
    Http::fake(['https://www.youtube.com/oembed*' => Http::sequence()
        ->push(['title' => 'Factory tour', 'author_name' => 'Fixture Textiles'])
        ->push(['title' => 'Factory tour update', 'author_name' => 'Fixture Textiles'])
        ->push(['title' => 'Reach sales@example.test', 'author_name' => 'Fixture Textiles'])]);
    $youtube = app(YouTube::class);
    $video = $youtube->check('VideoID1234');
    expect($video->isVisible())->toBeFalse();

    $reviewer = User::factory()->staff(Roles::CATALOG)->create()->fresh();
    app(ReviewVideo::class)->decide($reviewer, ModerationScan::query()->sole(), ReviewDecision::Cleared, true, 'Reviewed the video.');
    expect($video->fresh()->isVisible())->toBeTrue();

    $video = $youtube->check('VideoID1234');
    expect($video->status)->toBe(YoutubeVideoStatus::ChangedAfterApproval)->and($video->isVisible())->toBeTrue();
    $video = $youtube->check('VideoID1234');
    expect($video->status)->toBe(YoutubeVideoStatus::Hidden)->and($video->isVisible())->toBeFalse();
});

it('rejects an unavailable video and scans the description when the data API is configured', function () {
    Http::preventStrayRequests();
    config(['marketplace.youtube_key' => 'fixture-key']);
    Http::fake([
        'https://www.youtube.com/oembed*' => Http::sequence()->pushStatus(404)->push(['title' => 'Factory tour', 'author_name' => 'Fixture Textiles']),
        'https://youtube.googleapis.com/youtube/v3/videos*' => Http::response(['items' => [[
            'snippet' => ['description' => 'Call +91 98765 43210'],
            'status' => ['privacyStatus' => 'public', 'embeddable' => true],
        ]]]),
    ]);

    $youtube = app(YouTube::class);
    expect(fn () => $youtube->check('VideoID1234'))->toThrow(ValidationException::class);
    expect($youtube->check('VideoID1234')->status)->toBe(YoutubeVideoStatus::Hidden);
});

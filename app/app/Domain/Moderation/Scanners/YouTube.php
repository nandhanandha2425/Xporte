<?php

namespace App\Domain\Moderation\Scanners;

use App\Domain\Moderation\ContactInfoDetector;
use App\Enums\ScanStatus;
use App\Enums\YoutubeVideoStatus;
use App\Models\ModerationScan;
use App\Models\YoutubeVideo;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

final class YouTube
{
    public function __construct(private readonly ContactInfoDetector $detector) {}

    public function videoId(string $url): string
    {
        $parts = parse_url(trim($url));
        $id = null;
        if (is_array($parts) && in_array($parts['scheme'] ?? '', ['http', 'https'], true)
            && ! isset($parts['user']) && ! isset($parts['port'])) {
            $host = strtolower($parts['host'] ?? '');
            $path = trim($parts['path'] ?? '', '/');
            if ($host === 'youtu.be') {
                $id = $path;
            } elseif (in_array($host, ['youtube.com', 'www.youtube.com', 'm.youtube.com'], true)) {
                if ($path === 'watch') {
                    parse_str($parts['query'] ?? '', $parameters);
                    $id = $parameters['v'] ?? null;
                } elseif (preg_match('~^(?:shorts|embed)/([^/]+)$~D', $path, $matches) === 1) {
                    $id = $matches[1];
                }
            }
        }
        if (! is_string($id) || preg_match('/^[A-Za-z0-9_-]{11}$/D', $id) !== 1) {
            throw ValidationException::withMessages(['video' => 'Enter a YouTube video URL.']);
        }

        return $id;
    }

    public function check(string $id): YoutubeVideo
    {
        if (preg_match('/^[A-Za-z0-9_-]{11}$/D', $id) !== 1) {
            throw ValidationException::withMessages(['video' => 'The video ID is invalid.']);
        }

        $client = Http::acceptJson()->connectTimeout(3)->timeout(8)->withoutRedirecting();
        try {
            $embed = $client->get('https://www.youtube.com/oembed', [
                'url' => 'https://www.youtube.com/watch?v='.$id,
                'format' => 'json',
            ]);
            $key = config('marketplace.youtube_key');
            $video = is_string($key) && $key !== ''
                ? $client->withHeaders(['X-Goog-Api-Key' => $key])->get('https://youtube.googleapis.com/youtube/v3/videos', [
                    'id' => $id,
                    'part' => 'snippet,status',
                ])->json('items.0')
                : null;
        } catch (ConnectionException) {
            throw ValidationException::withMessages(['video' => 'The YouTube check timed out. Try again shortly.']);
        }
        if (! $embed->successful() || (is_string($key) && $key !== '' && ! is_array($video))) {
            throw ValidationException::withMessages(['video' => 'The video could not be verified as available for embedding.']);
        }

        $title = (string) $embed->json('title', '');
        $channel = (string) $embed->json('author_name', '');
        $description = (string) data_get($video, 'snippet.description', '');
        if (trim($title) === '' || trim($channel) === '') {
            throw ValidationException::withMessages(['video' => 'YouTube did not return complete video details.']);
        }

        $public = $video === null ? null : data_get($video, 'status.privacyStatus') === 'public';
        $embeddable = $video === null || data_get($video, 'status.embeddable') === true;
        $findings = [];
        foreach (['title' => $title, 'channel' => $channel, 'description' => $description] as $field => $text) {
            foreach ($this->detector->detect($text) as $finding) {
                $findings[] = [...$finding, 'part' => $field];
            }
        }
        $title = mb_substr($title, 0, 300);
        $channel = mb_substr($channel, 0, 200);

        return DB::transaction(function () use ($id, $title, $channel, $description, $public, $embeddable, $findings): YoutubeVideo {
            YoutubeVideo::query()->firstOrCreate(['video_id' => $id]);
            $record = YoutubeVideo::query()->where('video_id', $id)->lockForUpdate()->firstOrFail();
            $descriptionHash = $public === null ? $record->description_hash : hash('sha256', $description);
            $changed = $record->title !== $title || $record->channel_title !== $channel || $record->description_hash !== $descriptionHash;
            $status = $record->status;
            if ($status !== YoutubeVideoStatus::Rejected) {
                $status = match (true) {
                    $findings !== [], $public === false, ! $embeddable => YoutubeVideoStatus::Hidden,
                    $status === YoutubeVideoStatus::Hidden && $changed => YoutubeVideoStatus::Pending,
                    $changed && $status === YoutubeVideoStatus::Approved => YoutubeVideoStatus::ChangedAfterApproval,
                    default => $status,
                };
            }
            $record->update([
                'title' => $title,
                'channel_title' => $channel,
                'description_hash' => $descriptionHash,
                'is_public' => $public ?? $record->is_public,
                'is_embeddable' => $embeddable,
                'status' => $status,
                'last_checked_at' => now(),
                'changed_at' => $changed ? now() : $record->changed_at,
            ]);

            if ($status === YoutubeVideoStatus::Hidden) {
                DB::table('catalog_vendors')->where('youtube_video_id', $id)->update(['youtube_video_id' => null]);
                DB::table('catalog_products')->where('youtube_video_id', $id)->update(['youtube_video_id' => null]);
            }

            if ($changed || $record->wasChanged('status')) {
                ModerationScan::query()->create([
                    'scannable_type' => $record->getMorphClass(),
                    'scannable_id' => $record->getKey(),
                    'scanner' => 'youtube',
                    'status' => ScanStatus::Completed,
                    'outcome' => $status === YoutubeVideoStatus::Hidden || $status === YoutubeVideoStatus::ChangedAfterApproval ? 'flagged' : 'clean',
                    'findings' => $findings,
                    'finished_at' => now(),
                ]);
            }

            return $record;
        });
    }
}

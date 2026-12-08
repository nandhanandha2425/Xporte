<?php

namespace App\Domain\Security;

use App\Models\Media;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The only way a stored file reaches a browser (docs/plan.md §5 level 2, PV-08).
 *
 * Links are signed, expire after five minutes and work only for the user they were issued to; the controller also
 * checks MediaPolicy on every download. Files are streamed from private storage with headers that stop the browser
 * from guessing the type, running anything inside the file, caching it or sending its address onwards.
 */
final class SecureFiles
{
    public const int LINK_MINUTES = 5;

    /** Types a browser may show directly. Everything else downloads. */
    private const array INLINE_TYPES = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];

    /** Document types the upload pipeline accepts (v2.1 #4). They always download. */
    private const array DOWNLOAD_TYPES = [
        'application/pdf',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    ];

    public function temporaryUrl(Media $media, User $viewer): string
    {
        return URL::temporarySignedRoute('files.show', now()->addMinutes(self::LINK_MINUTES), [
            'media' => $media->uuid,
            'viewer' => $viewer->getKey(),
        ]);
    }

    public function response(Media $media): StreamedResponse
    {
        abort_unless($media->disk === 'local', 404);

        $disk = Storage::disk($media->disk);
        $path = $media->getPathRelativeToRoot();
        $root = realpath($disk->path(''));
        $resolved = realpath($disk->path($path));
        abort_unless($disk->fileExists($path) && $root !== false && $resolved !== false && str_starts_with($resolved, $root.DIRECTORY_SEPARATOR), 404);

        $mime = (string) $media->mime_type;
        $inline = in_array($mime, self::INLINE_TYPES, true);
        $type = $inline || in_array($mime, self::DOWNLOAD_TYPES, true) ? $mime : 'application/octet-stream';

        $fileName = str_replace(['/', '\\'], '-', $media->file_name);
        $fallback = Str::of(Str::ascii($fileName))->replaceMatches('/[^A-Za-z0-9._-]+/', '-')->trim('-')->limit(100, '')->value();

        return new StreamedResponse(function () use ($disk, $path): void {
            $stream = $disk->readStream($path);
            if (is_resource($stream)) {
                fpassthru($stream);
                fclose($stream);
            }
        }, 200, [
            'Content-Type' => $type,
            'Content-Length' => (string) $disk->size($path),
            'Content-Disposition' => HeaderUtils::makeDisposition(
                $inline ? HeaderUtils::DISPOSITION_INLINE : HeaderUtils::DISPOSITION_ATTACHMENT,
                $fileName,
                $fallback === '' ? 'file' : $fallback,
            ),
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox",
            'Cache-Control' => 'private, no-store, max-age=0',
            'Referrer-Policy' => 'no-referrer',
            'Cross-Origin-Resource-Policy' => 'same-origin',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }
}

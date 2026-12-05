<?php

namespace App\Domain\Moderation;

use App\Enums\ModerationStatus;
use App\Models\Media;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

final class ApprovedImagePublisher
{
    public function publish(Media $image, string $directory): string
    {
        if ($image->disk !== 'local' || ! in_array($image->moderation_status, [ModerationStatus::Clean, ModerationStatus::Cleared], true)
            || ! in_array($image->mime_type, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            throw ValidationException::withMessages(['image' => 'The image must complete moderation before publishing.']);
        }

        $source = Storage::disk('local')->path($image->getPathRelativeToRoot());
        $bytes = is_file($source) ? file_get_contents($source) : false;
        $decoded = $bytes === false ? false : @imagecreatefromstring($bytes);
        if ($decoded === false) {
            throw ValidationException::withMessages(['image' => 'The checked image is missing or unreadable.']);
        }

        $width = imagesx($decoded);
        $height = imagesy($decoded);
        if (max($width, $height) > 1920) {
            $factor = 1920 / max($width, $height);
            $scaled = imagescale($decoded, max(1, (int) round($width * $factor)), max(1, (int) round($height * $factor)));
            if ($scaled === false) {
                throw ValidationException::withMessages(['image' => 'The image could not be resized.']);
            }
            $decoded = $scaled;
        }

        $path = $directory.'/'.$image->uuid.'.webp';
        $destination = Storage::disk('public')->path($path);
        $targetDirectory = dirname($destination);
        if (! is_dir($targetDirectory) && ! @mkdir($targetDirectory, 0755, true) && ! is_dir($targetDirectory)) {
            throw ValidationException::withMessages(['image' => 'The public image directory is unavailable.']);
        }
        $temporary = $targetDirectory.'/.'.bin2hex(random_bytes(16)).'.tmp';
        try {
            if (! imagewebp($decoded, $temporary, 86) || ! is_file($temporary) || filesize($temporary) === 0
                || ! rename($temporary, $destination)) {
                throw ValidationException::withMessages(['image' => 'The public image could not be generated.']);
            }
        } finally {
            if (is_file($temporary)) {
                unlink($temporary);
            }
        }

        return $path;
    }
}

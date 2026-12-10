<?php

namespace App\Domain\Moderation;

enum UploadType: string
{
    case Jpeg = 'jpg';
    case Png = 'png';
    case Webp = 'webp';
    case Pdf = 'pdf';
    case Word = 'docx';
    case Spreadsheet = 'xlsx';
    case Mp4 = 'mp4';
    case Webm = 'webm';

    public const int MAX_BYTES = 10 * 1024 * 1024;

    /** A supplier showroom clip is far larger than a document; keep the ceiling tight but usable. */
    public const int MAX_VIDEO_BYTES = 50 * 1024 * 1024;

    public function isVideo(): bool
    {
        return $this === self::Mp4 || $this === self::Webm;
    }

    public function maxBytes(): int
    {
        return $this->isVideo() ? self::MAX_VIDEO_BYTES : self::MAX_BYTES;
    }

    public static function verify(string $path, string $originalName): self
    {
        $size = is_file($path) ? filesize($path) : false;
        if ($size === false || $size < 1) {
            throw new RejectedUpload('Files must be readable.');
        }

        $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        $type = self::tryFrom($extension === 'jpeg' ? 'jpg' : $extension);
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($path);
        $allowedMime = match ($type) {
            self::Jpeg => ['image/jpeg'],
            self::Png => ['image/png'],
            self::Webp => ['image/webp'],
            self::Pdf => ['application/pdf'],
            self::Word => ['application/zip', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
            self::Spreadsheet => ['application/zip', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
            self::Mp4 => ['video/mp4'],
            self::Webm => ['video/webm'],
            null => [],
        };
        if ($type === null || ! in_array($mime, $allowedMime, true)) {
            throw new RejectedUpload('The file type is unsupported or does not match its extension.');
        }

        // The ceiling depends on the type, so it is checked after the format is known.
        if ($size > $type->maxBytes()) {
            $limit = $type->isVideo() ? '50 MB' : '10 MB';
            throw new RejectedUpload("Files must be no larger than {$limit}.");
        }

        return $type;
    }
}

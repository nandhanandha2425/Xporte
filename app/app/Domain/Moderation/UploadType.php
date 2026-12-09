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

    public const int MAX_BYTES = 10 * 1024 * 1024;

    public static function verify(string $path, string $originalName): self
    {
        $size = is_file($path) ? filesize($path) : false;
        if ($size === false || $size < 1 || $size > self::MAX_BYTES) {
            throw new RejectedUpload('Files must be readable and no larger than 10 MB.');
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
            null => [],
        };
        if ($type === null || ! in_array($mime, $allowedMime, true)) {
            throw new RejectedUpload('The file type is unsupported or does not match its extension.');
        }

        return $type;
    }
}

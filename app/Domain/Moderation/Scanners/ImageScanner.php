<?php

namespace App\Domain\Moderation\Scanners;

use App\Domain\Moderation\ContactInfoDetector;
use App\Domain\Moderation\RejectedUpload;
use App\Domain\Moderation\UploadType;
use App\Support\Database\Dialect;

final class ImageScanner
{
    private const int MAX_PIXELS = 16_000_000;

    public function __construct(
        private readonly ContactInfoDetector $detector,
        private readonly ScanProcess $process,
    ) {}

    public function sanitise(string $source, string $destination, UploadType $type): void
    {
        $dimensions = @getimagesize($source);
        if ($dimensions === false || $dimensions[0] * $dimensions[1] > self::MAX_PIXELS) {
            throw new RejectedUpload('The image is unreadable or exceeds the permitted dimensions.');
        }

        $original = file_get_contents($source);
        if ($original === false || $this->isAnimated($original, $type)) {
            throw new RejectedUpload('Use a single-frame JPEG, PNG or WebP image.');
        }

        $image = @imagecreatefromstring($original);
        if ($image === false) {
            throw new RejectedUpload('The image cannot be decoded.');
        }
        imagesavealpha($image, true);

        $written = match ($type) {
            UploadType::Jpeg => imagejpeg($image, $destination, 90),
            UploadType::Png => imagepng($image, $destination),
            UploadType::Webp => imagewebp($image, $destination, 90),
            default => false,
        };

        if (! $written || ! is_file($destination) || filesize($destination) === 0) {
            throw new RejectedUpload('The image cannot be safely re-encoded.');
        }
    }

    /** @return list<array{kind: string, match: string, requires_review: bool}> */
    public function scan(string $image, float $deadline): array
    {
        // Shared hosting cannot execute tesseract or zbarimg. Reading text out of the pixels is therefore
        // impossible there, and the only honest signal we can give staff is that the file was not text-inspected.
        // Approval stays mandatory, so nothing reaches a buyer without a person looking at it.
        if (! Dialect::hasModerationTooling()) {
            return [[
                'kind' => 'unscanned_pixels',
                'match' => 'Image text could not be read on this server; review the image by eye.',
                'requires_review' => true,
            ]];
        }

        $ocr = $this->process->run(['tesseract', $image, 'stdout', '-l', 'eng'], $deadline, environment: ['OMP_THREAD_LIMIT' => '1']);
        $codes = $this->process->run(['zbarimg', '--quiet', '--nodbus', '--raw', $image], $deadline);

        // zbarimg exits with code 4 if the image was processed but contains no barcode.
        if ($ocr['status'] !== 0 || ! in_array($codes['status'], [0, 4], true)) {
            throw new RejectedUpload('The image scan did not finish successfully.');
        }

        $findings = $this->detector->detect($ocr['output']);
        if ($codes['status'] === 0 && trim($codes['output']) === '') {
            $findings[] = ['kind' => 'barcode', 'match' => 'Barcode detected', 'requires_review' => true];
        }
        foreach (preg_split('/\R/', trim($codes['output'])) ?: [] as $code) {
            if ($code !== '') {
                $text = mb_scrub($code, 'UTF-8');
                $findings[] = ['kind' => 'barcode', 'match' => mb_substr($text, 0, 240), 'requires_review' => true];
                array_push($findings, ...$this->detector->detect($text));
            }
        }

        return $findings;
    }

    private function isAnimated(string $contents, UploadType $type): bool
    {
        // In animated PNGs acTL appears before IDAT. Animated WebP uses an ANIM chunk.
        return match ($type) {
            UploadType::Png => str_contains($contents, 'acTL'),
            UploadType::Webp => str_contains($contents, 'ANIM'),
            default => false,
        };
    }
}

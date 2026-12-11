<?php

namespace App\Domain\Moderation;

use App\Domain\Moderation\Scanners\ClamAv;
use App\Domain\Moderation\Scanners\ImageScanner;
use App\Domain\Moderation\Scanners\OfficeArchive;
use App\Domain\Moderation\Scanners\OfficeRenderer;
use App\Domain\Moderation\Scanners\PdfScanner;
use App\Support\Database\Dialect;

final class ModerationPipeline
{
    /** Formats the pipeline can sanitise with GD alone, without any external binary. */
    private const array IMAGE_TYPES = [UploadType::Jpeg, UploadType::Png, UploadType::Webp];

    public function __construct(
        private readonly ClamAv $malware,
        private readonly ImageScanner $images,
        private readonly PdfScanner $pdfs,
        private readonly OfficeArchive $archives,
        private readonly OfficeRenderer $office,
    ) {}

    /**
     * The caller owns the private scratch directory and its cleanup. A result is returned only after all checks.
     *
     * @return array{path: string, extension: string, findings: list<array{kind: string, match: string, requires_review: bool, page?: int, part?: string}>}
     */
    public function scan(string $source, string $originalName, string $directory): array
    {
        $deadline = hrtime(true) / 1e9 + 260;
        $type = UploadType::verify($source, $originalName);

        // Shared hosting has no ClamAV, no OCR and no LibreOffice, so a PDF, DOCX or XLSX cannot be inspected at
        // all. Refuse it instead of storing something we could not check (docs/hostinger-deployment.md).
        if (Dialect::hasModerationTooling() === false && ! in_array($type, self::IMAGE_TYPES, true)) {
            throw new RejectedUpload('Only JPEG, PNG and WebP images can be uploaded on this server. Convert the document to an image or contact us for another way to send it.');
        }

        // Shared hosting and the Render preview run no ClamAV daemon. Only images get this far there, and they are
        // re-encoded by GD (which discards anything that is not pixels) and always held for staff approval below.
        if (Dialect::hasModerationTooling()) {
            $this->malware->requireClean($source);
        }

        // A showroom clip. Nothing here can decode video frames, so the file is scanned for malware and its container
        // is verified, but its contents are never inspected. It is always handed to staff rather than auto-approved.
        if ($type->isVideo()) {
            $path = $directory.'/checked.'.$type->value;
            if (! copy($source, $path)) {
                throw new RejectedUpload('The video could not be stored.');
            }
            UploadType::verify($path, 'checked.'.$type->value);

            return [
                'path' => $path,
                'extension' => $type->value,
                'findings' => [[
                    'kind' => 'unreviewed_video',
                    'match' => 'Video content was not inspected; watch the clip before approving it.',
                    'requires_review' => true,
                ]],
            ];
        }

        if (in_array($type, self::IMAGE_TYPES, true)) {
            $path = $directory.'/checked.'.$type->value;
            $this->images->sanitise($source, $path, $type);

            return ['path' => $path, 'extension' => $type->value, 'findings' => $this->images->scan($path, $deadline)];
        }

        $findings = [];
        if ($type !== UploadType::Pdf) {
            $findings = $this->archives->scan($source, $type, $directory, $deadline);
            $rendered = $directory.'/rendered.pdf';
            $this->office->render($source, $type, $rendered, $deadline);
            $this->malware->requireClean($rendered);
            $source = $rendered;
        }

        array_push($findings, ...$this->pdfs->scan($source, $directory, $deadline));
        $path = $directory.'/checked.pdf';
        $this->pdfs->sanitise($source, $path, $deadline);
        UploadType::verify($path, 'checked.pdf');

        return ['path' => $path, 'extension' => 'pdf', 'findings' => $findings];
    }
}

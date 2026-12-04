<?php

namespace App\Domain\Moderation;

use App\Domain\Moderation\Scanners\ClamAv;
use App\Domain\Moderation\Scanners\ImageScanner;
use App\Domain\Moderation\Scanners\OfficeArchive;
use App\Domain\Moderation\Scanners\OfficeRenderer;
use App\Domain\Moderation\Scanners\PdfScanner;

final class ModerationPipeline
{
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
        $this->malware->requireClean($source);

        if (in_array($type, [UploadType::Jpeg, UploadType::Png, UploadType::Webp], true)) {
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

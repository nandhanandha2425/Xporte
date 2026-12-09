<?php

namespace App\Domain\Moderation\Scanners;

use App\Domain\Moderation\ContactInfoDetector;
use App\Domain\Moderation\RejectedUpload;

final class PdfScanner
{
    public const int MAX_PAGES = 50;

    public function __construct(
        private readonly ImageScanner $images,
        private readonly ContactInfoDetector $detector,
        private readonly ScanProcess $process,
    ) {}

    /**
     * Scan both text and rendered content of every page.
     *
     * @return list<array{kind: string, match: string, requires_review: bool, page: int}>
     */
    public function scan(string $source, string $directory, float $deadline): array
    {
        $this->run(['qpdf', '--is-encrypted', $source], $deadline, expectedStatus: 2);
        $this->run(['qpdf', '--check', $source], $deadline);
        $structure = $this->run(['qpdf', '--json', '--json-key=qpdf', '--json-stream-data=none', $source], $deadline, maxOutput: 8_388_608);
        if (preg_match('~"/(?:AA|OpenAction|JS|JavaScript|Launch|EmbeddedFiles?|RichMedia|SubmitForm|ImportData|XFA|FileAttachment|GoTo[RE]|URI)"~', $structure) === 1) {
            throw new RejectedUpload('PDFs with interactive actions, links or embedded files are unsupported.');
        }
        $pageCount = trim($this->run(['qpdf', '--show-npages', $source], $deadline));
        if (! ctype_digit($pageCount) || (int) $pageCount < 1 || (int) $pageCount > self::MAX_PAGES) {
            throw new RejectedUpload('PDF files must contain between 1 and 50 pages.');
        }

        $raster = $directory.'/page';
        $findings = [];
        for ($page = 1; $page <= (int) $pageCount; $page++) {
            $text = $this->run(['pdftotext', '-f', (string) $page, '-l', (string) $page, '-enc', 'UTF-8', $source, '-'], $deadline);
            $this->run(['pdftoppm', '-f', (string) $page, '-l', (string) $page, '-singlefile', '-scale-to', '2200', '-png', $source, $raster], $deadline);
            try {
                foreach ([...$this->detector->detect($text), ...$this->images->scan($raster.'.png', $deadline)] as $finding) {
                    $findings[] = [...$finding, 'page' => $page];
                    if (count($findings) > 3000) {
                        throw new RejectedUpload('There are too many findings to safely process this PDF.');
                    }
                }
            } finally {
                if (is_file($raster.'.png')) {
                    unlink($raster.'.png');
                }
            }
        }

        return $findings;
    }

    public function sanitise(string $source, string $destination, float $deadline): void
    {
        // Rebuild page objects so page-level and embedded-resource metadata cannot pass through.
        $rendered = dirname($destination).'/rebuilt.pdf';
        $this->run(['pdftocairo', '-pdf', '-origpagesizes', $source, $rendered], $deadline);
        $this->run([
            'qpdf', '--remove-info', '--remove-metadata', '--empty', '--pages', $rendered, '1-z', '--', $destination,
        ], $deadline);
    }

    /** @param list<string> $command */
    private function run(array $command, float $deadline, int $expectedStatus = 0, int $maxOutput = 1_048_576): string
    {
        $result = $this->process->run($command, $deadline, $maxOutput);
        if ($result['status'] !== $expectedStatus) {
            throw new RejectedUpload('The PDF could not be processed safely. Encrypted or damaged PDFs are rejected.');
        }

        return $result['output'];
    }
}

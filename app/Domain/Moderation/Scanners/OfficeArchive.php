<?php

namespace App\Domain\Moderation\Scanners;

use App\Domain\Moderation\ContactInfoDetector;
use App\Domain\Moderation\RejectedUpload;
use App\Domain\Moderation\UploadType;
use DOMDocument;
use DOMElement;
use ZipArchive;

final class OfficeArchive
{
    private const int MAX_ENTRIES = 500;

    private const int MAX_EXPANDED_BYTES = 40 * 1024 * 1024;

    private const int MAX_COMPRESSION_RATIO = 200;

    public function __construct(
        private readonly ContactInfoDetector $detector,
        private readonly ImageScanner $images,
    ) {}

    /** @return list<array{kind: string, match: string, requires_review: bool, part: string}> */
    public function scan(string $path, UploadType $type, string $directory, float $deadline): array
    {
        $archive = new ZipArchive;
        if ($archive->open($path, ZipArchive::RDONLY | ZipArchive::CHECKCONS) !== true) {
            throw new RejectedUpload('The Office document cannot be read as an archive.');
        }

        try {
            $entries = $this->validateEntries($archive);
            $main = $type === UploadType::Word ? 'word/document.xml' : 'xl/workbook.xml';
            if (! isset($entries['[Content_Types].xml'], $entries[$main])) {
                throw new RejectedUpload('The Office file does not match its declared document type.');
            }

            $findings = [];
            foreach ($entries as $name => $index) {
                if (hrtime(true) / 1e9 >= $deadline) {
                    throw new RejectedUpload('The Office scan exceeded its time limit.');
                }
                $content = $archive->getFromIndex($index);
                if ($content === false) {
                    throw new RejectedUpload('An Office document component could not be read.');
                }
                $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
                $result = match ($extension) {
                    'xml', 'rels' => $this->scanXml($content, $name, $main),
                    'png', 'jpg', 'jpeg', 'webp' => $this->scanImage($content, $name, $directory, $deadline),
                    default => throw new RejectedUpload('Embedded files are unsupported in Office documents.'),
                };

                foreach ($result as $finding) {
                    $findings[] = [...$finding, 'part' => $name];
                }
            }

            return $findings;
        } finally {
            $archive->close();
        }
    }

    /** @return array<string, int> */
    private function validateEntries(ZipArchive $archive): array
    {
        if ($archive->numFiles > self::MAX_ENTRIES) {
            throw new RejectedUpload('The Office archive contains too many parts.');
        }

        $expandedBytes = 0;
        $entries = [];
        for ($index = 0; $index < $archive->numFiles; $index++) {
            $entry = $archive->statIndex($index);
            if ($entry === false) {
                throw new RejectedUpload('The Office archive directory could not be read.');
            }

            $name = $entry['name'];
            $expandedBytes += $entry['size'];
            if ($entry['size'] > UploadType::MAX_BYTES
                || $expandedBytes > self::MAX_EXPANDED_BYTES
                || $entry['size'] > max(1, $entry['comp_size']) * self::MAX_COMPRESSION_RATIO) {
                throw new RejectedUpload('The Office archive exceeds its expansion limits.');
            }
            if ($entry['encryption_method'] !== ZipArchive::EM_NONE
                || preg_match('~(?:^/|\\\\|:|(?:^|/)\.\.(?:/|$)|[\x00-\x1f])~', $name) === 1) {
                throw new RejectedUpload('Encrypted or invalid entries are not accepted in Office documents.');
            }
            if ($archive->getExternalAttributesIndex($index, $opsys, $attr)
                && $opsys === ZipArchive::OPSYS_UNIX
                && ((($attr >> 16) & 0170000) === 0120000)) {
                throw new RejectedUpload('Symbolic links are not accepted in Office documents.');
            }
            if (str_ends_with($name, '/')) {
                continue;
            }
            if (isset($entries[$name]) || preg_match('~(?:vbaProject|macroSheet|externalLinks|/embeddings/|/activeX/)~i', $name) === 1) {
                throw new RejectedUpload('Macros, external links and embedded objects are not accepted.');
            }

            $entries[$name] = $index;
        }

        return $entries;
    }

    /** @return list<array{kind: string, match: string, requires_review: bool}> */
    private function scanXml(string $content, string $name, string $main): array
    {
        $doc = new DOMDocument;
        $doc->resolveExternals = false;
        $doc->substituteEntities = false;
        if (stripos(str_replace("\0", '', $content), '<!DOCTYPE') !== false
            || ! @$doc->loadXML($content, LIBXML_NONET)
            || $doc->doctype !== null
            || $doc->documentElement === null) {
            throw new RejectedUpload('An Office XML component is malformed or unsafe.');
        }

        $blocks = [];
        $matchedMainType = false;
        foreach ($doc->getElementsByTagName('*') as $element) {
            if ($name === '[Content_Types].xml' && $element->localName === 'Override' && $element->getAttribute('PartName') === '/'.$main) {
                $expected = $main === 'word/document.xml'
                    ? 'application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml'
                    : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml';
                $matchedMainType = $element->getAttribute('ContentType') === $expected;
            }
            if ($element->localName === 'Relationship' && (
                strcasecmp($element->getAttribute('TargetMode'), 'External') === 0
                || preg_match('~^(?:[a-z][a-z0-9+.-]*:|//)~i', trim($element->getAttribute('Target'))) === 1
            )) {
                throw new RejectedUpload('External Office relationships are not accepted.');
            }
            if (in_array($element->localName, ['p', 'si', 'is'], true)) {
                $blocks[] = $this->joinedText($element);
            } elseif (in_array($element->localName, ['t', 'v', 'f', 'instrText'], true)) {
                $blocks[] = $element->textContent;
            }
        }
        if ($name === '[Content_Types].xml' && ! $matchedMainType) {
            throw new RejectedUpload('The Office document package declares an unsupported content type.');
        }

        return $this->detector->detect(implode("\n", $blocks));
    }

    private function joinedText(DOMElement $block): string
    {
        $runs = [];
        foreach ($block->getElementsByTagNameNS('*', 't') as $run) {
            $runs[] = $run->textContent;
        }

        return implode('', $runs);
    }

    /** @return list<array{kind: string, match: string, requires_review: bool}> */
    private function scanImage(string $content, string $name, string $directory, float $deadline): array
    {
        $original = $directory.'/embedded-original';
        $sanitised = $directory.'/embedded-sanitised';
        try {
            if (file_put_contents($original, $content) !== strlen($content)) {
                throw new RejectedUpload('An embedded Office image could not be stored for scanning.');
            }
            $type = UploadType::verify($original, $name);
            $this->images->sanitise($original, $sanitised, $type);

            return $this->images->scan($sanitised, $deadline);
        } finally {
            foreach ([$original, $sanitised] as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
        }
    }
}

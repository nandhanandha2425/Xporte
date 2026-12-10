<?php

use App\Domain\Moderation\RejectedUpload;
use App\Domain\Moderation\Scanners\ClamAv;
use App\Domain\Moderation\Scanners\ImageScanner;
use App\Domain\Moderation\Scanners\OfficeArchive;
use App\Domain\Moderation\Scanners\OfficeRenderer;
use App\Domain\Moderation\Scanners\ScanProcess;
use App\Domain\Moderation\Scanners\YouTube;
use App\Domain\Moderation\UploadType;
use App\Support\Database\Dialect;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Tests\Support\DocumentFixture;

// These flows upload files and publish them, which requires the ClamAV/OCR pipeline in the container image.
// Shared hosting has no such pipeline: images are held for staff review instead (UPLOAD_MODERATION_PROFILE=shared),
// so the auto-clean path asserted here cannot occur there. Skipped rather than weakened.
beforeEach(function (): void {
    if (! Dialect::hasModerationTooling()) {
        $this->markTestSkipped('Requires the container moderation pipeline (ClamAV, Tesseract, zbar).');
    }
});

beforeEach(function () {
    $this->directory = sys_get_temp_dir().'/moderation-gap-'.bin2hex(random_bytes(8));
    mkdir($this->directory, 0700);
});

afterEach(function () {
    if (isset($this->directory)) {
        File::deleteDirectory($this->directory);
    }
});

it('enforces process deadlines and output limits and preserves exit status', function () {
    $runner = new ScanProcess;
    $deadline = hrtime(true) / 1e9 + 10;
    expect($runner->run([PHP_BINARY, '-r', 'fwrite(STDOUT, "ok"); exit(7);'], $deadline))
        ->toBe(['status' => 7, 'output' => 'ok'])
        ->and(fn () => $runner->run([PHP_BINARY, '-r', 'echo "large output";'], $deadline, 3))
        ->toThrow(RejectedUpload::class, 'output limit')
        ->and(fn () => $runner->run([PHP_BINARY, '-r', ''], 0))
        ->toThrow(RejectedUpload::class, 'time limit');
});

it('rejects missing empty oversized and unsupported uploads', function () {
    $path = $this->directory.'/file';
    expect(fn () => UploadType::verify($path, 'file.pdf'))->toThrow(RejectedUpload::class);
    file_put_contents($path, '');
    expect(fn () => UploadType::verify($path, 'file.pdf'))->toThrow(RejectedUpload::class);
    file_put_contents($path, str_repeat('x', UploadType::MAX_BYTES + 1));
    expect(fn () => UploadType::verify($path, 'file.pdf'))->toThrow(RejectedUpload::class);
    file_put_contents($path, 'text');
    expect(fn () => UploadType::verify($path, 'file.exe'))->toThrow(RejectedUpload::class);
});

it('rejects unreadable and animated images and unsupported output types', function () {
    $source = $this->directory.'/image';
    $output = $this->directory.'/output';
    $scanner = app(ImageScanner::class);
    file_put_contents($source, 'not an image');
    expect(fn () => $scanner->sanitise($source, $output, UploadType::Png))->toThrow(RejectedUpload::class, 'unreadable');
    $image = imagecreatetruecolor(2, 2);
    imagepng($image, $source);
    expect(fn () => $scanner->sanitise($source, $output, UploadType::Pdf))->toThrow(RejectedUpload::class, 're-encoded');
    file_put_contents($source, 'acTL', FILE_APPEND);
    expect(fn () => $scanner->sanitise($source, $output, UploadType::Png))->toThrow(RejectedUpload::class, 'single-frame');
});

it('validates Office packages and refuses unsafe XML and paths', function (array $extras, string $message) {
    $path = $this->directory.'/document.docx';
    DocumentFixture::word($path, ['Material'], $extras);
    expect(fn () => app(OfficeArchive::class)->scan($path, UploadType::Word, $this->directory, hrtime(true) / 1e9 + 10))
        ->toThrow(RejectedUpload::class, $message);
})->with([
    'XXE' => [['word/unsafe.xml' => '<!DOCTYPE x [<!ENTITY e SYSTEM "file:///etc/passwd">]><x>&e;</x>'], 'malformed or unsafe'],
    'malformed XML' => [['word/unsafe.xml' => '<broken>'], 'malformed or unsafe'],
    'path traversal' => [['../unsafe.xml' => '<x/>'], 'invalid entries'],
    'unsupported attachment' => [['word/extra.bin' => 'data'], 'Embedded files'],
    'external URI' => [['word/links.rels' => '<Relationships><Relationship Target="https://example.test"/></Relationships>'], 'External Office relationships'],
    'wrong content type' => [['[Content_Types].xml' => '<Types/>'], 'unsupported content type'],
]);

it('rejects missing archive parts and expired archive scans', function () {
    $path = $this->directory.'/document.docx';
    $archive = app(OfficeArchive::class);
    file_put_contents($path, 'invalid');
    expect(fn () => $archive->scan($path, UploadType::Word, $this->directory, 0))->toThrow(RejectedUpload::class, 'cannot be read');
    DocumentFixture::word($path, ['Material']);
    expect(fn () => $archive->scan($path, UploadType::Spreadsheet, $this->directory, hrtime(true) / 1e9 + 10))
        ->toThrow(RejectedUpload::class, 'declared document type')
        ->and(fn () => $archive->scan($path, UploadType::Word, $this->directory, 0))->toThrow(RejectedUpload::class, 'time limit');
});

it('validates renderer input and unreadable antivirus input', function () {
    expect(fn () => app(OfficeRenderer::class)->render('missing', UploadType::Pdf, 'output', 0))
        ->toThrow(RejectedUpload::class, 'only accepts')
        ->and(fn () => app(ClamAv::class)->requireClean($this->directory.'/missing'))
        ->toThrow(RejectedUpload::class, 'could not read');
});

it('rejects Office archives with embedded images safely, macros, symlinks, and excessive parts', function () {
    $archive = app(OfficeArchive::class);
    $deadline = hrtime(true) / 1e9 + 10;

    $imageFile = $this->directory.'/tiny.png';
    $image = imagecreatetruecolor(4, 4);
    imagepng($image, $imageFile);
    $pngBytes = (string) file_get_contents($imageFile);

    $wordWithImage = $this->directory.'/with-image.docx';
    DocumentFixture::word($wordWithImage, ['Industrial packaging'], ['word/media/pic.png' => $pngBytes]);
    expect($archive->scan($wordWithImage, UploadType::Word, $this->directory, $deadline))->toBe([]);

    $workbook = $this->directory.'/spec.xlsx';
    DocumentFixture::workbook($workbook);
    expect($archive->scan($workbook, UploadType::Spreadsheet, $this->directory, $deadline))->toBe([]);

    $macro = $this->directory.'/macro.docx';
    DocumentFixture::word($macro, ['Macro'], ['word/vbaProject.bin' => 'vba']);
    expect(fn () => $archive->scan($macro, UploadType::Word, $this->directory, $deadline))
        ->toThrow(RejectedUpload::class, 'Macros');

    $symlinkZip = $this->directory.'/symlink.docx';
    DocumentFixture::word($symlinkZip, ['Link']);
    $zip = new ZipArchive;
    $zip->open($symlinkZip);
    $zip->addFromString('word/link.xml', '<x/>');
    $zip->setExternalAttributesName('word/link.xml', ZipArchive::OPSYS_UNIX, (0120777 << 16));
    $zip->close();
    expect(fn () => $archive->scan($symlinkZip, UploadType::Word, $this->directory, $deadline))
        ->toThrow(RejectedUpload::class, 'Symbolic links');

    $crowdedZip = $this->directory.'/too-many.docx';
    $many = [];
    for ($i = 1; $i <= 502; $i++) {
        $many["word/extra{$i}.xml"] = '<x/>';
    }
    DocumentFixture::word($crowdedZip, ['Too many'], $many);
    expect(fn () => $archive->scan($crowdedZip, UploadType::Word, $this->directory, $deadline))
        ->toThrow(RejectedUpload::class, 'too many parts');
});

it('rejects unreachable, oversized, or invalid ClamAV scan responses', function () {
    $file = $this->directory.'/sample.txt';
    file_put_contents($file, 'hello world');

    config(['marketplace.clamav.host' => '127.0.0.1', 'marketplace.clamav.port' => 1]);
    expect(fn () => app(ClamAv::class)->requireClean($file))
        ->toThrow(RejectedUpload::class, 'could not connect');

    $largeFile = $this->directory.'/oversized.bin';
    $fp = fopen($largeFile, 'wb');
    ftruncate($fp, UploadType::MAX_BYTES + 1);
    fclose($fp);

    $serverScript = <<<'PHP'
    $server = stream_socket_server('tcp://127.0.0.1:0');
    $name = stream_socket_get_name($server, false);
    echo substr(strrchr($name, ':'), 1) . "\n";
    fflush(STDOUT);
    foreach ([1, 2, 3] as $round) {
        $conn = @stream_socket_accept($server, 5);
        if (! $conn) {
            break;
        }
        if ($round === 1) {
            $buf = '';
            while (! feof($conn)) {
                $chunk = fread($conn, 65536);
                if ($chunk === '' || $chunk === false) {
                    break;
                }
                $buf .= $chunk;
                if (str_ends_with($buf, "\0\0\0\0")) {
                    fwrite($conn, "stream: UNKNOWN_REPLY\0");
                    break;
                }
            }
        } elseif ($round === 2) {
            fread($conn, 32);
        } else {
            while (! feof($conn)) {
                $chunk = fread($conn, 65536);
                if ($chunk === '' || $chunk === false) {
                    break;
                }
            }
        }
        fclose($conn);
    }
    fclose($server);
    PHP;

    $proc = proc_open([PHP_BINARY, '-r', $serverScript], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    expect(is_resource($proc))->toBeTrue();
    $port = (int) trim((string) fgets($pipes[1]));
    config(['marketplace.clamav.port' => $port]);

    try {
        expect(fn () => app(ClamAv::class)->requireClean($file))
            ->toThrow(RejectedUpload::class, 'complete scan result');
        expect(fn () => app(ClamAv::class)->requireClean($largeFile))
            ->toThrow(RejectedUpload::class, 'complete file');
        // The stream backstop: verify() enforces the real per-format limit, so shrink the cap to prove it fires
        // without pushing fifty megabytes through the socket.
        expect(fn () => app(ClamAv::class)->requireClean($largeFile, 1024))
            ->toThrow(RejectedUpload::class, 'size limit');
    } finally {
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($proc);
    }
});

it('validates YouTube identifiers and incomplete responses offline', function () {
    Http::preventStrayRequests();
    config(['marketplace.youtube_key' => null]);
    Http::fake(['https://www.youtube.com/oembed*' => Http::response(['title' => '', 'author_name' => 'Channel'])]);
    $youtube = app(YouTube::class);
    expect($youtube->videoId('https://youtube.com/shorts/VideoID1234'))->toBe('VideoID1234')
        ->and($youtube->videoId('https://youtube.com/embed/VideoID1234'))->toBe('VideoID1234')
        ->and(fn () => $youtube->videoId('https://user@youtube.com/watch?v=VideoID1234'))->toThrow(ValidationException::class)
        ->and(fn () => $youtube->check('bad'))->toThrow(ValidationException::class)
        ->and(fn () => $youtube->check('VideoID1234'))->toThrow(ValidationException::class, 'complete video details');
});

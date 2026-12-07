<?php

use App\Domain\Moderation\RejectedUpload;
use App\Domain\Moderation\Scanners\ClamAv;
use App\Domain\Moderation\Scanners\ImageScanner;
use App\Domain\Moderation\Scanners\OfficeArchive;
use App\Domain\Moderation\Scanners\OfficeRenderer;
use App\Domain\Moderation\Scanners\ScanProcess;
use App\Domain\Moderation\Scanners\YouTube;
use App\Domain\Moderation\UploadType;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Tests\Support\DocumentFixture;

beforeEach(function () {
    $this->directory = sys_get_temp_dir().'/moderation-gap-'.bin2hex(random_bytes(8));
    mkdir($this->directory, 0700);
});

afterEach(function () {
    File::deleteDirectory($this->directory);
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

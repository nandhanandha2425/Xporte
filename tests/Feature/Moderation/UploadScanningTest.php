<?php

use App\Domain\Moderation\ModerationPipeline;
use App\Domain\Moderation\QuarantineUploads;
use App\Domain\Moderation\RejectedUpload;
use App\Domain\Moderation\Scanners\ClamAv;
use App\Domain\Moderation\Scanners\OfficeArchive;
use App\Domain\Moderation\UploadType;
use App\Enums\ModerationStatus;
use App\Enums\ScanStatus;
use App\Jobs\ScanUpload;
use App\Models\ModerationScan;
use App\Models\Vendor;
use App\Support\Database\Dialect;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;
use Tests\Support\DocumentFixture;

uses(RefreshDatabase::class);

// These flows upload files and publish them, which requires the ClamAV/OCR pipeline in the container image.
// Shared hosting has no such pipeline: images are held for staff review instead (UPLOAD_MODERATION_PROFILE=shared),
// so the auto-clean path asserted here cannot occur there. Skipped rather than weakened.
beforeEach(function (): void {
    if (! Dialect::hasModerationTooling()) {
        $this->markTestSkipped('Requires the container moderation pipeline (ClamAV, Tesseract, zbar).');
    }
});

beforeEach(function () {
    $this->directory = sys_get_temp_dir().'/moderation-test-'.bin2hex(random_bytes(8));
    mkdir($this->directory, 0700);
});

afterEach(function () {
    if (isset($this->directory)) {
        File::deleteDirectory($this->directory);
    }
});

it('flags contact information from the last page and creates a separate PDF rendition', function () {
    $source = $this->directory.'/original.pdf';
    DocumentFixture::pdf($source, ['Material list', 'Quantity and colour', 'Questions: contact@example.test']);

    $result = app(ModerationPipeline::class)->scan($source, 'original.pdf', $this->directory);

    expect($result['path'])->toBe($this->directory.'/checked.pdf')
        ->and(UploadType::verify($result['path'], 'checked.pdf'))->toBe(UploadType::Pdf)
        ->and(array_column($result['findings'], 'page'))->not->toBeEmpty()->each->toBe(3);
});

it('finds image OCR and barcodes in a standalone image and on the last scanned PDF page', function () {
    $picture = imagecreatetruecolor(1200, 600);
    $white = imagecolorallocate($picture, 255, 255, 255);
    $black = imagecolorallocate($picture, 0, 0, 0);
    imagefill($picture, 0, 0, $white);
    $font = '/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf';
    imagefttext($picture, 42, 0, 60, 100, $black, $font, 'Call 98765 43210');
    $qr = new QRCode(new QROptions(['outputType' => QRCode::OUTPUT_IMAGE_PNG, 'outputBase64' => false, 'scale' => 12]));
    $symbol = imagecreatefromstring($qr->render('Fixture QR code for moderation'));
    imagecopy($picture, $symbol, 55, 155, 0, 0, imagesx($symbol), imagesy($symbol));
    $source = $this->directory.'/picture.jpg';
    imagejpeg($picture, $source, 95);

    $pipeline = app(ModerationPipeline::class);
    $result = $pipeline->scan($source, 'picture.jpg', $this->directory);
    expect(array_column($result['findings'], 'kind'))->toContain('phone', 'barcode');

    $scan = $this->directory.'/image-only.pdf';
    $marker = '<metadata>PRIVATE_FIXTURE_AUTHOR_LOCATION</metadata>';
    DocumentFixture::scannedPdf($scan, (string) file_get_contents($source), $marker);
    $result = $pipeline->scan($scan, 'image-only.pdf', $this->directory);

    expect(array_column($result['findings'], 'kind'))->toContain('phone', 'barcode')
        ->and(array_column($result['findings'], 'page'))->each->toBe(2)
        ->and((new Process(['qpdf', '--qdf', '--object-streams=disable', $result['path'], '-']))->mustRun()->getOutput())
        ->not->toContain('PRIVATE_FIXTURE_AUTHOR_LOCATION');
});

it('rejects a PDF over the permitted page count and mismatched file extensions', function () {
    $source = $this->directory.'/large.pdf';
    DocumentFixture::pdf($source, array_fill(0, 51, 'Book section'));

    expect(fn () => app(ModerationPipeline::class)->scan($source, 'large.pdf', $this->directory))
        ->toThrow(RejectedUpload::class, 'between 1 and 50 pages')
        ->and(fn () => UploadType::verify($source, 'wrong.jpg'))->toThrow(RejectedUpload::class, 'does not match');
});

it('rejects an encrypted PDF', function () {
    $source = $this->directory.'/original.pdf';
    $encrypted = $this->directory.'/protected.pdf';
    DocumentFixture::pdf($source, ['Material list']);
    (new Process(['qpdf', '--encrypt', 'fixture-password', 'fixture-owner', '256', '--', $source, $encrypted]))->mustRun();

    expect(fn () => app(ModerationPipeline::class)->scan($encrypted, 'protected.pdf', $this->directory))->toThrow(RejectedUpload::class);
});

it('scans Office text including the last document part and rejects unsafe archives', function () {
    $office = app(OfficeArchive::class);
    $source = $this->directory.'/supplier.docx';
    DocumentFixture::word($source, ['Material list', 'Contact sales@example.test']);
    $inspect = fn () => $office->scan($source, UploadType::Word, $this->directory, hrtime(true) / 1e9 + 10);

    expect(array_column($inspect(), 'match'))->toContain('sales@example.test');

    DocumentFixture::word($source, ['Materials'], ['word/vbaProject.bin' => 'test marker']);
    expect($inspect)->toThrow(RejectedUpload::class, 'Macros');

    DocumentFixture::word($source, ['Materials'], ['word/embeddings/attachment.zip' => 'nested file marker']);
    expect($inspect)->toThrow(RejectedUpload::class);

    DocumentFixture::word($source, ['Materials'], ['word/_rels/document.xml.rels' => '<Relationships><Relationship TargetMode="External" Target="https://example.test"/></Relationships>']);
    expect($inspect)->toThrow(RejectedUpload::class, 'External Office relationships');

    DocumentFixture::word($source, ['Materials'], ['word/large.xml' => '<element>'.str_repeat('A', 500_000).'</element>']);
    expect($inspect)->toThrow(RejectedUpload::class, 'expansion limits');
});

it('rejects the inert standard antivirus test signature through the ClamAV service', function () {
    $source = $this->directory.'/antivirus-test-fixture';
    file_put_contents($source, 'X5O!P%@AP[4\PZX54(P^)7CC)7}$EICAR-STANDARD-ANTIVIRUS-TEST-FILE!$H+H*');

    expect(fn () => app(ClamAv::class)->requireClean($source))->toThrow(RejectedUpload::class, 'ClamAV flagged');
});

it('keeps originals quarantined and promotes only scanned copies', function () {
    Storage::fake('quarantine');
    Storage::fake('local');
    Queue::fake();

    $source = $this->directory.'/catalog.pdf';
    DocumentFixture::pdf($source, ['Fabric weight and lead time']);
    $vendor = Vendor::factory()->create();
    $media = app(QuarantineUploads::class)->store($vendor, new UploadedFile($source, 'catalog.pdf', test: true), 'documents');
    $relativePath = $media->getPathRelativeToRoot();
    Storage::disk('quarantine')->assertExists($relativePath);
    Storage::disk('local')->assertMissing($relativePath);
    $scan = ModerationScan::query()->sole();
    $job = new ScanUpload((int) $scan->getKey());
    $job->handle(app(ModerationPipeline::class));

    $media->refresh();
    expect($scan->refresh()->status)->toBe(ScanStatus::Completed)
        ->and($media->moderation_status)->toBe(ModerationStatus::Clean)
        ->and($media->disk)->toBe('local');
    Storage::disk('local')->assertExists($media->getPathRelativeToRoot());
    Storage::disk('quarantine')->assertMissing($relativePath);
    $job->handle(app(ModerationPipeline::class));
    expect(ModerationScan::query()->count())->toBe(1);
});

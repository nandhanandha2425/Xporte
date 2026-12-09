<?php

use App\Domain\Moderation\ApprovedImagePublisher;
use App\Domain\Moderation\QuarantineUploads;
use App\Enums\ModerationStatus;
use App\Models\Catalog\CatalogProduct;
use App\Models\Catalog\CatalogVendor;
use App\Models\Media;
use App\Models\Product;
use App\Support\Database\Dialect;
use Database\Seeders\DemoCatalogSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\RefreshDatabaseWithCatalog;

/*
 * PV-08 (docs/plan.md §12), the public half: public storage holds only the images the catalog shows, each one
 * re-encoded so that camera, location and author metadata never reach it. Private files and signed links are covered
 * by SecureFilesTest.
 */

uses(RefreshDatabaseWithCatalog::class);

// The public catalog here is built from uploaded images that must pass the container moderation pipeline before
// they can be published. Shared hosting holds every image for staff review instead, so the auto-approved fixtures
// this suite relies on cannot exist there.
beforeEach(function (): void {
    if (! Dialect::hasModerationTooling()) {
        $this->markTestSkipped('Requires the container moderation pipeline (ClamAV, Tesseract, zbar).');
    }
});

const PV08_MARKER = 'PV08-CAMERA-SERIAL-ROOFTOP-GPS';

/** A JPEG photo carrying the marker in its EXIF description and in a comment segment. */
function photoWithMetadata(): UploadedFile
{
    $image = imagecreatetruecolor(800, 600);
    imagefill($image, 0, 0, (int) imagecolorallocate($image, 214, 205, 190));
    imagefilledrectangle($image, 180, 120, 620, 480, (int) imagecolorallocate($image, 120, 90, 60));
    ob_start();
    imagejpeg($image, null, 90);
    $jpeg = (string) ob_get_clean();

    // EXIF: a big-endian TIFF header and one IFD entry, ImageDescription (0x010E, ASCII), holding the marker.
    $text = PV08_MARKER."\0";
    $tiff = 'MM'.pack('nN', 0x2A, 8).pack('n', 1).pack('nnNN', 0x010E, 2, strlen($text), 26).pack('N', 0).$text;
    $exif = "Exif\0\0".$tiff;
    $comment = 'Shot at '.PV08_MARKER;
    $jpeg = substr($jpeg, 0, 2)
        ."\xFF\xE1".pack('n', strlen($exif) + 2).$exif
        ."\xFF\xFE".pack('n', strlen($comment) + 2).$comment
        .substr($jpeg, 2);

    $path = tempnam(sys_get_temp_dir(), 'pv08');
    file_put_contents($path, $jpeg);

    return new UploadedFile($path, 'factory-floor.jpg', 'image/jpeg', null, true);
}

beforeEach(function () {
    Storage::fake('local');
    Storage::fake('quarantine');
    Storage::fake('public');
    $this->seed(DemoCatalogSeeder::class);
});

it('keeps public storage to the images the catalog shows, without metadata', function () {
    $shown = collect(CatalogProduct::query()->pluck('images'))
        ->flatten(1)
        ->pluck('url')
        ->merge(CatalogVendor::query()->whereNotNull('logo_url')->pluck('logo_url'))
        ->map(fn (string $url): string => Str::after($url, '/storage/'))
        ->sort()->values()->all();
    $stored = collect(Storage::disk('public')->allFiles())->sort()->values()->all();

    expect($stored)->not->toBeEmpty()->toBe($shown);
    foreach ($stored as $path) {
        $bytes = (string) Storage::disk('public')->get($path);
        expect(substr($bytes, 0, 4).substr($bytes, 8, 4))->toBe('RIFFWEBP', "{$path} is not a WebP rendition");
        // WebP keeps metadata in EXIF and XMP chunks; the re-encoded renditions have neither.
        expect($bytes)->not->toContain('EXIF')->not->toContain('XMP ');
    }

    // The originals stay on the private disks.
    foreach (Storage::disk('local')->allFiles() as $private) {
        expect($stored)->not->toContain($private);
    }
});

it('removes camera and location metadata when an approved photo is published', function () {
    config(['queue.default' => 'sync']); // scan the upload in this process
    $upload = photoWithMetadata();
    expect(exif_read_data($upload->getPathname())['ImageDescription'] ?? null)->toBe(PV08_MARKER); // the fixture is valid

    $product = Product::query()->firstOrFail();
    $media = app(QuarantineUploads::class)->store($product, $upload, 'images');
    $media = Media::query()->findOrFail($media->id);
    expect($media->moderation_status)->toBe(ModerationStatus::Clean);

    $published = app(ApprovedImagePublisher::class)->publish($media, 'products/'.$product->id);
    $bytes = (string) Storage::disk('public')->get($published);
    expect($published)->toEndWith('.webp')
        ->and($bytes)->not->toContain(PV08_MARKER)
        ->and($bytes)->not->toContain('Exif')
        ->and(getimagesizefromstring($bytes)['mime'] ?? null)->toBe('image/webp');

    // Images that have not cleared moderation are never published.
    $media->forceFill(['moderation_status' => ModerationStatus::Flagged])->save();
    expect(fn () => app(ApprovedImagePublisher::class)->publish($media, 'products/'.$product->id))
        ->toThrow(ValidationException::class);
});

<?php

use App\Domain\Moderation\RejectedUpload;
use App\Domain\Moderation\UploadType;

/*
 * A supplier may upload a showroom clip as well as paste a YouTube link, so the upload type has to recognise MP4 and
 * WebM and hold them to a larger ceiling than a document. The real per-format limit lives here; the ClamAV stream cap
 * is only a backstop.
 */

beforeEach(function (): void {
    $this->directory = sys_get_temp_dir().'/upload-type-'.bin2hex(random_bytes(8));
    mkdir($this->directory, 0700);
});

afterEach(function (): void {
    if (! isset($this->directory) || ! is_dir($this->directory)) {
        return;
    }
    foreach (glob($this->directory.'/*') ?: [] as $file) {
        @unlink($file);
    }
    @rmdir($this->directory);
});

/** Write a file whose first bytes identify it, then optionally pad it to $size bytes. */
function uploadFixture(string $directory, string $name, string $magic, int $size = 0): string
{
    $path = $directory.'/'.$name;
    file_put_contents($path, $magic);

    if ($size > strlen($magic)) {
        $handle = fopen($path, 'r+b');
        ftruncate($handle, $size);
        fclose($handle);
    }

    return $path;
}

it('accepts an MP4 and a WebM clip', function () {
    // Minimal ftyp box, as every MP4 begins.
    $mp4 = uploadFixture($this->directory, 'showroom.mp4', "\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom");
    expect(UploadType::verify($mp4, 'showroom.mp4'))->toBe(UploadType::Mp4);

    // An EBML header naming the webm DocType, which is what finfo keys on.
    $webm = uploadFixture($this->directory, 'showroom.webm', "\x1A\x45\xDF\xA3\x9F\x42\x86\x81\x01\x42\xF7\x81\x01\x42\xF2\x81\x04\x42\xF3\x81\x08\x42\x82\x84webm\x42\x87\x81\x02\x42\x85\x81\x02");
    expect(UploadType::verify($webm, 'showroom.webm'))->toBe(UploadType::Webm);
});

it('allows a clip far larger than a document but still bounded', function () {
    $big = uploadFixture($this->directory, 'big.mp4', "\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom", 30 * 1024 * 1024);
    expect(UploadType::verify($big, 'big.mp4'))->toBe(UploadType::Mp4);

    $tooBig = uploadFixture($this->directory, 'huge.mp4', "\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom", UploadType::MAX_VIDEO_BYTES + 1);
    expect(fn () => UploadType::verify($tooBig, 'huge.mp4'))
        ->toThrow(RejectedUpload::class, '50 MB');
});

it('keeps the smaller ceiling for documents', function () {
    // Padded rather than sparse: finfo must still recognise a PDF, or the format check would fire first.
    $big = $this->directory.'/report.pdf';
    file_put_contents($big, "%PDF-1.7\n".str_repeat(' ', UploadType::MAX_BYTES));

    expect(fn () => UploadType::verify($big, 'report.pdf'))
        ->toThrow(RejectedUpload::class, '10 MB');
});

it('refuses a video whose contents do not match its extension', function () {
    $fake = uploadFixture($this->directory, 'fake.mp4', "%PDF-1.7\n");
    expect(fn () => UploadType::verify($fake, 'fake.mp4'))
        ->toThrow(RejectedUpload::class, 'unsupported or does not match');
});

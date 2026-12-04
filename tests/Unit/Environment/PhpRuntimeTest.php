<?php

use Symfony\Component\Process\Process;

it('runs on PHP 8.4', function () {
    expect(PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION)->toBe('8.4');
});

it('loads every PHP extension the marketplace relies on', function (string $extension) {
    expect(extension_loaded($extension))->toBeTrue("PHP extension {$extension} is missing");
})->with(['bcmath', 'exif', 'fileinfo', 'gd', 'intl', 'mbstring', 'pcntl', 'pdo_pgsql', 'zip', 'Zend OPcache']);

it('reads and writes JPEG, PNG and WebP images with FreeType text', function () {
    $gd = gd_info();

    expect($gd['JPEG Support'])->toBeTrue()
        ->and($gd['PNG Support'])->toBeTrue()
        ->and($gd['WebP Support'])->toBeTrue()
        ->and($gd['FreeType Support'])->toBeTrue();
});

it('has the moderation tool chain installed', function (array $command) {
    $process = new Process($command);
    $process->setTimeout(30)->run();

    expect($process->isSuccessful())->toBeTrue(implode(' ', $command).' failed: '.$process->getErrorOutput());
})->with([
    'tesseract (OCR)' => [['tesseract', '--version']],
    'zbarimg (QR codes and barcodes)' => [['zbarimg', '--version']],
    'pdftotext (PDF text layer)' => [['pdftotext', '-v']],
    'pdftoppm (PDF page rendering)' => [['pdftoppm', '-v']],
    'pdfinfo (page count, encryption)' => [['pdfinfo', '-v']],
    'exiftool (metadata removal)' => [['exiftool', '-ver']],
    'qpdf (PDF structure and encryption)' => [['qpdf', '--version']],
]);

it('has English OCR data for tesseract', function () {
    $process = new Process(['tesseract', '--list-langs']);
    $process->setTimeout(30)->run();

    expect(preg_split('/\R/', trim($process->getOutput())))->toContain('eng');
});

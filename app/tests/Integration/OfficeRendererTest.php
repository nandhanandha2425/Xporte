<?php

use App\Domain\Moderation\ModerationPipeline;
use App\Domain\Moderation\RejectedUpload;
use Illuminate\Support\Facades\File;
use Tests\Support\DocumentFixture;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function () {
    $this->directory = sys_get_temp_dir().'/office-renderer-test-'.bin2hex(random_bytes(8));
    mkdir($this->directory, 0700);
});

afterEach(function () {
    File::deleteDirectory($this->directory);
});

it('renders and scans every DOCX page before sharing a PDF rendition', function () {
    $source = $this->directory.'/supplier.docx';
    DocumentFixture::word($source, ['Materials and lead times', 'Phone: +91 98765 43210']);

    $result = app(ModerationPipeline::class)->scan($source, 'supplier.docx', $this->directory);

    expect($result['extension'])->toBe('pdf')
        ->and(array_column($result['findings'], 'page'))->toContain(2);
});

it('applies the page limit to rendered Office pages', function () {
    $source = $this->directory.'/supplier.docx';
    DocumentFixture::word($source, array_fill(0, 51, 'Supplier specifications'));

    expect(fn () => app(ModerationPipeline::class)->scan($source, 'supplier.docx', $this->directory))
        ->toThrow(RejectedUpload::class, 'between 1 and 50 pages');
});

it('renders workbook print pages in the network-isolated Office service', function () {
    $source = $this->directory.'/supplier.xlsx';
    DocumentFixture::workbook($source);

    $result = app(ModerationPipeline::class)->scan($source, 'supplier.xlsx', $this->directory);

    expect($result['extension'])->toBe('pdf')->and($result['findings'])->toBe([]);
});

<?php

use App\Auth\Roles;
use App\Domain\Security\SecureFiles;
use App\Enums\ModerationStatus;
use App\Enums\VendorStatus;
use App\Models\Media;
use App\Models\ProductRevision;
use App\Models\User;
use App\Models\Vendor;
use App\Support\Database\Dialect;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

// The public catalog here is built from uploaded images that must pass the container moderation pipeline before
// they can be published. Shared hosting holds every image for staff review instead, so the auto-approved fixtures
// this suite relies on cannot exist there.
beforeEach(function (): void {
    if (! Dialect::hasModerationTooling()) {
        $this->markTestSkipped('Requires the container moderation pipeline (ClamAV, Tesseract, zbar).');
    }
});

beforeEach(function () {
    Storage::fake('local');
    Storage::fake('quarantine');
    $vendor = Vendor::factory()->status(VendorStatus::Approved)->create();
    $this->owner = User::factory()->vendor($vendor)->create()->fresh();
    $this->file = $vendor->addMediaFromString('%PDF-1.4 fixture')
        ->usingFileName('business-document.pdf')->toMediaCollection('documents', 'local');
    $this->file->forceFill(['moderation_status' => ModerationStatus::Clean])->save();
    $this->files = app(SecureFiles::class);
});

it('streams a private document only with a signed link for the signed-in owner', function () {
    $link = $this->files->temporaryUrl($this->file, $this->owner);

    $this->get($link)->assertRedirect(route('login'));
    $this->actingAs($this->owner)->get($link)
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Referrer-Policy', 'no-referrer')
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertDownload('business-document.pdf')
        ->assertStreamedContent('%PDF-1.4 fixture');
    expect($this->get($link)->headers->get('Cache-Control'))->toContain('no-store');

    $this->get(route('files.show', ['media' => $this->file->uuid]))->assertForbidden();
    $this->get($link.'&tampered=1')->assertForbidden();
    $this->travel(SecureFiles::LINK_MINUTES + 1)->minutes();
    $this->get($link)->assertForbidden();
});

it('binds links to the viewer and hides other vendors’ files', function () {
    $reviewer = User::factory()->staff(Roles::ADMIN)->create()->fresh();
    $this->actingAs($reviewer)->get($this->files->temporaryUrl($this->file, $this->owner))->assertForbidden();

    $other = User::factory()->vendor(Vendor::factory()->status(VendorStatus::Approved)->create())->create()->fresh();
    $this->actingAs($other)->get($this->files->temporaryUrl($this->file, $other))->assertNotFound();
});

it('refuses quarantined and missing files', function () {
    $path = $this->file->getPathRelativeToRoot();
    Storage::disk('quarantine')->put($path, '%PDF-1.4 fixture');
    $this->file->update(['disk' => 'quarantine']);
    $link = $this->files->temporaryUrl($this->file, $this->owner);

    $this->actingAs($this->owner)->get($link)->assertNotFound();

    $this->file->update(['disk' => 'local']);
    Storage::disk('local')->delete($path);
    $this->get($link)->assertNotFound();
});

it('lets product reviewers open private revision files', function () {
    $revision = ProductRevision::factory()->create();
    $file = new Media([
        'name' => 'Specification',
        'file_name' => 'specification.pdf',
        'mime_type' => 'application/pdf',
        'collection_name' => 'specifications',
        'disk' => 'local',
        'size' => 16,
        'manipulations' => [],
        'custom_properties' => [],
        'generated_conversions' => [],
        'responsive_images' => [],
        'moderation_status' => ModerationStatus::Clean,
    ]);
    $file->model()->associate($revision);
    $file->save();
    Storage::disk('local')->put($file->getPathRelativeToRoot(), '%PDF-1.4 fixture');

    $reviewer = User::factory()->staff(Roles::CATALOG)->create()->fresh();
    $this->actingAs($reviewer)->get($this->files->temporaryUrl($file, $reviewer))->assertOk();

    $staffWithoutPermission = User::factory()->staff(null)->create()->fresh();
    $this->actingAs($staffWithoutPermission)
        ->get($this->files->temporaryUrl($file, $staffWithoutPermission))->assertForbidden();
});
